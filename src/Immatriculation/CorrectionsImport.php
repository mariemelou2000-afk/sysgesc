<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Acces\Permission;
use App\Attestation\MatriculeSigne;
use App\Codification\BlocMatricule;
use App\Codification\CodesMatricule;
use App\Codification\MatriculeDecode;
use App\Codification\Sequence;
use App\Codification\Versions;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Rubriques;
use App\Immatriculation\Dto\SaisieMatricule;
use App\Immatriculation\Entity\MatriculeHistorique;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Matricule importé mal recopié (docs/12, 28/12/2026) : le document fait foi, pas la fiche. Le super-administrateur
 * saisit donc le matricule exact, avec un motif ; l'ancien reste dans l'historique. Un matricule généré ici n'y a pas droit.
 */
final readonly class CorrectionsImport
{
    public function __construct(
        private EntityManagerInterface $em,
        private CodesMatricule $codes,
        private GenerationMatricule $generation,
        private Versions $versions,
        private Sequence $sequence,
        private AlertesSequence $alertes,
        private Rubriques $rubriques,
        private Controles $controles,
        private Calendrier $calendrier,
        private TranslatorInterface $traducteur,
        private MatriculeSigne $signe,
    ) {
    }

    /** @return array<string, mixed> lecture du matricule saisi, ou de l'actuel s'il n'y a pas encore de saisie */
    public function apercu(Etablissement $e, ?string $saisi): array
    {
        $saisi = trim((string) $saisi);
        $actuel = $this->codes->decodeur()->decoder((string) $e->getMatricule());
        $lu = '' === $saisi ? $actuel : $this->codes->decodeur()->decoder($saisi);
        $fiche = $this->generation->blocs($e);
        $annee = $this->generation->anneeOuverture($e);
        $lignes = [];
        foreach (BlocMatricule::cases() as $bloc) {
            $lignes[] = $this->ligne($bloc->value, $lu->codes[$bloc->value] ?? null, $fiche[$bloc->value]['code'], $lu);
        }
        $lignes[] = $this->ligne(MatriculeDecode::NUMERO, null === $lu->numero ? null : \sprintf('%04d', $lu->numero), null, $lu);
        $lignes[] = $this->ligne(MatriculeDecode::ANNEE, null === $lu->annee ? null : (string) $lu->annee, null === $annee ? null : (string) $annee, $lu);

        return [
            'mode' => 'saisie',
            'matricule' => $e->getMatricule(),
            'saisi' => '' === $saisi ? null : $saisi,
            // I, l et 1 confondus : proposé, jamais appliqué d'office.
            'suggestion' => $actuel->suggestion,
            'conforme' => $lu->estConforme(),
            'blocs' => $lignes,
            'avertissements' => '' === $saisi ? [] : $this->avertissements($e, $lu),
        ];
    }

    public function corriger(Etablissement $e, SaisieMatricule $saisie, Utilisateur $auteur): void
    {
        $matricule = trim($saisie->matricule);
        try {
            $this->em->getConnection()->transactional(function () use ($e, $saisie, $matricule, $auteur): void {
                // Même ordre qu'une validation : ni les codes ni les numéros ne changent jusqu'à la fin.
                $this->versions->verrouiller();
                $this->rubriques->enregistrer(Rubriques::DOSSIER, $e, $auteur, Permission::MatriculeCorrectionExceptionnelle, function () use ($e, $saisie, $matricule, $auteur): void {
                    $this->signe->interdire($e);
                    if (!$e->estMatriculeImporte()) {
                        throw new ErreurMetier('matricule.non_importe', statut: 409);
                    }
                    $ancien = (string) $e->getMatricule();
                    if ($matricule === $ancien) {
                        throw new ErreurMetier('matricule.inchange', statut: 409);
                    }
                    $lu = $this->codes->decodeur()->decoder($matricule);
                    $maintenant = $this->calendrier->maintenant();
                    $this->em->persist(new MatriculeHistorique($e, $ancien, $matricule, trim($saisie->motif), $auteur, $maintenant));
                    // La base vérifie que la ligne d'historique existe avant d'accepter le nouveau matricule.
                    $this->em->flush();
                    $codes = array_map(static function (array $bloc): ?string {
                        $porteur = $bloc['elements'][array_key_last($bloc['elements']) ?? ''] ?? null;

                        return \is_array($porteur) && \is_string($porteur['code'] ?? null) ? $porteur['code'] : null;
                    }, $this->generation->blocs($e));
                    $e->remplacerMatriculeImporte($lu, $lu->instantane($codes, $maintenant), $this->numeroPris($e, $lu) ? null : $lu->numero);
                    $e->marquerModifie($auteur, $maintenant);
                    $this->em->flush();
                });
            });
        } catch (UniqueConstraintViolationException) {
            $controle = $this->controles->ouvrir();
            $controle->refuser('matricule', 'matricule.deja_utilise');
            $controle->terminer($saisie);
        }
        $proposition = $this->sequence->proposer();
        if (null !== $proposition) {
            $this->alertes->signalerImport($proposition['valeur']);
        }
    }

    /** @return list<string> */
    private function avertissements(Etablissement $e, MatriculeDecode $lu): array
    {
        return match (true) {
            !$lu->estConforme() => [$this->traducteur->trans('matricule.saisie.non_conforme')],
            $this->numeroPris($e, $lu) => [$this->traducteur->trans('matricule.saisie.numero_pris', ['%numero%' => \sprintf('%04d', $lu->numero)])],
            default => [],
        };
    }

    private function numeroPris(Etablissement $e, MatriculeDecode $lu): bool
    {
        $porteur = null === $lu->numero ? null : $this->em->getRepository(Etablissement::class)->findOneBy(['numeroOrdre' => $lu->numero]);

        return null !== $porteur && $porteur !== $e;
    }

    /** @return array{bloc: string, valeur: string|null, reconnu: bool, fiche: string|null} */
    private function ligne(string $bloc, ?string $valeur, ?string $fiche, MatriculeDecode $lu): array
    {
        return ['bloc' => $this->traducteur->trans("bloc.$bloc", domain: 'import'), 'valeur' => $valeur, 'reconnu' => null !== $valeur && !\in_array($bloc, $lu->inconnus, true), 'fiche' => $fiche];
    }
}
