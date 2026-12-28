<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

use App\Etablissement\Entity\Etablissement;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** « Ré-vérification conseillée » (docs/14 §7) : à part, pour ne pas ralentir un import. */
#[AsMessageHandler]
final readonly class SignalerChefHandler
{
    public function __construct(private EntityManagerInterface $em, private Notifier $notifier)
    {
    }

    public function __invoke(SignalerChef $message): void
    {
        $e = $this->em->find(Etablissement::class, $message->etablissement);
        if (null !== $e) {
            $this->notifier->notifierPerimetre(
                new Evenement('REVERIFICATION_CONSEILLEE', ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()], '/etablissements/'.$e->getId().'/compte', 'etablissement', $e->getId()),
                $e, $this->em->find(Utilisateur::class, $message->auteur),
            );
        }
    }
}
