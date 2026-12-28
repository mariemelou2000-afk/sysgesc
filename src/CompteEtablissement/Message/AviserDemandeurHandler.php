<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\StatutDemande;
use App\Utilisateur\Securite\CourrielLien;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Demande rejetée ou expirée ; un échec est repris (App\Notification\Reprises). */
#[AsMessageHandler]
final readonly class AviserDemandeurHandler
{
    public function __construct(private EntityManagerInterface $em, private CourrielLien $courriel)
    {
    }

    public function __invoke(AviserDemandeur $message): void
    {
        $demande = $this->em->find(DemandeCompte::class, $message->demande);
        $modele = match ($demande?->getStatut()) {
            StatutDemande::Rejetee => 'demande_rejetee',
            StatutDemande::Expiree => 'demande_expiree',
            default => null,
        };
        if (null !== $demande && null !== $modele) {
            $this->courriel->adresser($demande->getDemandeurEmail(), $demande->getLangue(), $modele, '/inscription/demande', parametres: [
                // Tel que le demandeur l'a écrit : rien du dossier.
                '%nom%' => $demande->saisie()->nom, '%motif%' => (string) $demande->getMotif(),
            ]);
        }
    }
}
