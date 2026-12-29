<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Entity\Attestation;
use App\Etablissement\Liens;
use Doctrine\ORM\EntityManagerInterface;

/** Ce que tout le monde peut lire d'une attestation : jamais de donnée personnelle (RG-82, docs/09 §4). */
final readonly class Verification
{
    public function __construct(private EntityManagerInterface $em, private Liens $liens, private Balises $balises)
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
            'etat' => $this->etat($attestation)->value,
            'nom' => $e->getNom(),
            'matricule' => $e->getMatricule(),
            'direction' => $this->liens->lien($e->getDirectionCourante())['libelle'],
            'statut_dossier' => $e->getStatutDossier()->value,
            'date_rn' => $e->getDateRn()?->format('Y-m-d'),
        ];
    }

    /** Un seul état, le plus important d'abord : « conforme » n'est dit que si tout a été vérifié. */
    private function etat(Attestation $attestation): EtatDocument
    {
        return match (true) {
            StatutAttestation::Annulee === $attestation->getStatut() => EtatDocument::Annulee,
            // Avant la signature : un document corrigé depuis ne sera jamais signé.
            $attestation->matriculeDepasse() => EtatDocument::MatriculeCorrige,
            null === $attestation->getPieceSignee() => EtatDocument::NonSignee,
            [] !== $attestation->donneesModifiees($this->balises->donnees($attestation->getEtablissement())) => EtatDocument::DonneesModifiees,
            default => EtatDocument::Conforme,
        };
    }
}
