<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Acces\Permission;
use App\Attestation\MatriculeSigne;
use App\Codification\BlocMatricule;
use App\Codification\MatriculeCompose;
use App\Codification\Versions;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Rubriques;
use App\Extension\EtatEtablissement;
use App\Immatriculation\Dto\CorrectionMatricule;
use App\Immatriculation\Entity\MatriculeHistorique;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Correction exceptionnelle (US-042, docs/12, 27/12/2026) : seuls les blocs désignés comme faux sont
 * recalculés d'après la fiche, corrigée au préalable ; les autres gardent le code de l'attribution (RG-10). Aucune saisie
 * libre, et même numéro d'ordre. Le reste du dossier peut être incomplet, par exemple après un import.
 */
final readonly class Corrections
{
    public function __construct(
        private EntityManagerInterface $em,
        private Versions $versions,
        private Rubriques $rubriques,
        private GenerationMatricule $generation,
        private Calendrier $calendrier,
        private TranslatorInterface $traducteur,
        private MatriculeSigne $signe,
    ) {
    }

    /**
     * @param list<BlocMatricule> $faux
     *
     * @return array<string, mixed>
     */
    public function apercu(Etablissement $e, ?int $annee, array $faux): array
    {
        $propose = $this->calculer($e, $annee, $faux);
        $fiche = $this->generation->blocs($e);
        $etendus = $this->etendus($e);

        return [
            'mode' => 'blocs',
            'matricule' => $e->getMatricule(),
            'propose' => $propose->matricule,
            'annee' => $propose->annee,
            'blocs' => array_map(static fn (BlocMatricule $b): array => [
                'bloc' => $b->value, 'actuel' => self::attribue($e, $b)['code'], 'fiche' => $fiche[$b->value]['code'], 'corrige' => \in_array($b, $faux, true),
                'etendu' => \in_array($b, $etendus, true),
            ], BlocMatricule::cases()),
        ];
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function historique(Etablissement $e): array
    {
        return array_map(static fn (MatriculeHistorique $h): array => [
            'id' => $h->getId(),
            'ancien' => $h->getAncienMatricule(),
            'nouveau' => $h->getNouveauMatricule(),
            'motif' => $h->getMotif(),
            'auteur' => $h->getCreePar()->getEmail(),
            'le' => $h->getCreeLe()->format(\DATE_ATOM),
        ], $this->em->getRepository(MatriculeHistorique::class)->findBy(['etablissement' => $e], ['id' => 'DESC']));
    }

    public function corriger(Etablissement $e, CorrectionMatricule $saisie, Utilisateur $auteur): void
    {
        $this->em->getConnection()->transactional(function () use ($e, $saisie, $auteur): void {
            // Même ordre que Validation : les codes ne changent plus jusqu'à la fin.
            $this->versions->verrouiller();
            $this->rubriques->enregistrer(Rubriques::DOSSIER, $e, $auteur, Permission::MatriculeCorrectionExceptionnelle, function () use ($e, $saisie, $auteur): void {
                $this->signe->interdire($e);
                $propose = $this->calculer($e, $saisie->annee, $saisie->blocs);
                $ancien = (string) $e->getMatricule();
                if ($propose->matricule !== $saisie->matricule) {
                    throw new ErreurMetier('matricule.apercu_depasse', ['matricule' => $propose->matricule], 409);
                }
                if ($propose->matricule === $ancien) {
                    throw new ErreurMetier('matricule.inchange', statut: 409);
                }
                $maintenant = $this->calendrier->maintenant();
                $this->em->persist(new MatriculeHistorique($e, $ancien, $propose->matricule, trim($saisie->motif), $auteur, $maintenant));
                // La base vérifie que la ligne d'historique existe avant d'accepter le nouveau matricule.
                $this->em->flush();
                $e->corrigerMatricule($propose);
                $e->marquerModifie($auteur, $maintenant);
                $this->em->flush();
            });
        });
    }

    /** @param list<BlocMatricule> $faux */
    private function calculer(Etablissement $e, ?int $annee, array $faux): MatriculeCompose
    {
        // Repris d'un document : il se ressaisit d'après ce document (CorrectionsImport).
        if ($e->estMatriculeImporte()) {
            throw new ErreurMetier('matricule.a_ressaisir', statut: 409);
        }
        $numero = $e->getNumeroOrdre();
        $annee ??= $e->getAnneeOuvertureMatricule();
        if (null === $e->getMatricule() || null === $numero || null === $annee) {
            throw new ErreurMetier('matricule.absent', statut: 409);
        }
        $this->generation->exigerAnnee($annee);
        $fiche = $this->generation->blocs($e);
        foreach (array_uintersect($faux, $this->etendus($e), static fn (BlocMatricule $a, BlocMatricule $b): int => $a->value <=> $b->value) as $bloc) {
            throw new ErreurMetier('matricule.bloc_etendu', ['bloc' => $this->traducteur->trans('matricule.bloc.'.$bloc->value)], 409);
        }
        $blocs = [];
        foreach (BlocMatricule::cases() as $bloc) {
            $corrige = \in_array($bloc, $faux, true);
            $blocs[$bloc->value] = $corrige ? $fiche[$bloc->value] : self::attribue($e, $bloc);
            if (null === $blocs[$bloc->value]['code']) {
                throw new ErreurMetier($corrige ? 'matricule.bloc_sans_code' : 'matricule.bloc_inconnu', ['bloc' => $this->traducteur->trans('matricule.bloc.'.$bloc->value)], 409);
            }
        }

        return $this->generation->assembler($blocs, $annee, $numero);
    }

    /** @return list<BlocMatricule> parties que la fiche décrit autrement depuis une extension : les recalculer fausserait le matricule */
    private function etendus(Etablissement $e): array
    {
        return EtatEtablissement::blocs($this->em->getRepository(Acte::class)->findBy(['etablissement' => $e, 'applique' => true]));
    }

    /** @return array{code: string|null, elements: array<string, mixed>} bloc tel qu'il a été attribué */
    private static function attribue(Etablissement $e, BlocMatricule $bloc): array
    {
        $elements = array_intersect_key($e->getMatriculeInstantane() ?? [], array_flip($bloc->elements()));
        $porteur = $elements[$bloc->porteur()] ?? null;
        $code = \is_array($porteur) ? $porteur['code_matricule'] ?? null : null;

        return ['code' => \is_string($code) ? $code : null, 'elements' => $elements];
    }
}
