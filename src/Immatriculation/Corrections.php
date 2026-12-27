<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Codification\MatriculeCompose;
use App\Codification\Versions;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Rubriques;
use App\Immatriculation\Dto\CorrectionMatricule;
use App\Immatriculation\Entity\MatriculeHistorique;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Correction exceptionnelle (US-042, docs/12, 27/12/2026) : le matricule est recalculé d'après la fiche, corrigée
 * au préalable, avec le même numéro d'ordre. Aucune saisie libre.
 */
final readonly class Corrections
{
    public function __construct(
        private EntityManagerInterface $em,
        private Versions $versions,
        private Rubriques $rubriques,
        private Dossiers $dossiers,
        private GenerationMatricule $generation,
        private Calendrier $calendrier,
    ) {
    }

    /** @return array<string, mixed> */
    public function apercu(Etablissement $e, ?int $annee): array
    {
        $propose = $this->calculer($e, $annee);

        return [
            'matricule' => $e->getMatricule(),
            'propose' => $propose->matricule,
            'annee' => $propose->annee,
            'historique' => array_map(static fn (MatriculeHistorique $h): array => [
                'id' => $h->getId(),
                'ancien' => $h->getAncienMatricule(),
                'nouveau' => $h->getNouveauMatricule(),
                'motif' => $h->getMotif(),
                'auteur' => $h->getCreePar()->getEmail(),
                'le' => $h->getCreeLe()->format(\DATE_ATOM),
            ], $this->em->getRepository(MatriculeHistorique::class)->findBy(['etablissement' => $e], ['id' => 'DESC'])),
        ];
    }

    public function corriger(Etablissement $e, CorrectionMatricule $saisie, Utilisateur $auteur): void
    {
        $this->em->getConnection()->transactional(function () use ($e, $saisie, $auteur): void {
            // Même ordre que Validation : les codes ne changent plus jusqu'à la fin.
            $this->versions->verrouiller();
            $this->rubriques->enregistrer(Rubriques::DOSSIER, $e, $auteur, function () use ($e, $saisie, $auteur): void {
                $propose = $this->calculer($e, $saisie->annee);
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

    private function calculer(Etablissement $e, ?int $annee): MatriculeCompose
    {
        $numero = $e->getNumeroOrdre();
        if (null === $e->getMatricule() || null === $numero) {
            throw new ErreurMetier('matricule.absent', statut: 409);
        }
        $this->generation->exigerAnnee($annee);
        $this->dossiers->exigerComplet($e);

        return $this->generation->composer($e, $annee ?? $e->getAnneeOuvertureMatricule(), $numero);
    }
}
