<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Entity\Attestation;
use App\Etablissement\Liens;
use Doctrine\ORM\EntityManagerInterface;

/** Ce que tout le monde peut lire d'une attestation : jamais de donnée personnelle (RG-82, docs/09 §4). */
final readonly class Verification
{
    public function __construct(private EntityManagerInterface $em, private Liens $liens)
    {
    }

    /** @return array<string, mixed>|null */
    public function pour(string $jeton): ?array
    {
        $attestation = $this->em->getRepository(Attestation::class)->findOneBy(['jetonVerification' => $jeton]);
        if (null === $attestation) {
            return null;
        }
        $e = $attestation->getEtablissement();

        // Champs choisis un par un : une donnée ajoutée à la fiche ne devient pas publique d'office.
        return [
            'annulee' => StatutAttestation::Annulee === $attestation->getStatut(),
            'nom' => $e->getNom(),
            'matricule' => $e->getMatricule(),
            // Le document porte un matricule corrigé depuis : il ne correspond plus au répertoire.
            'matricule_depasse' => $attestation->matriculeDepasse(),
            'direction' => $this->liens->lien($e->getDirectionCourante())['libelle'],
            'statut_dossier' => $e->getStatutDossier()->value,
            'date_rn' => $e->getDateRn()?->format('Y-m-d'),
        ];
    }
}
