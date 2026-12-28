<?php

declare(strict_types=1);

namespace App\Notification\Message;

use App\CompteEtablissement\AccesCompte;
use App\Notification\Catalogue;
use App\Notification\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Envoie le courriel d'une notification. Un échec est inscrit dans celle-ci, puis repris (voir Reprises). */
#[AsMessageHandler]
final readonly class EnvoyerCourrielHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private Catalogue $catalogue,
        private MailerInterface $courriels,
        private TranslatorInterface $traducteur,
        private ClockInterface $horloge,
        private LoggerInterface $logger,
        private AccesCompte $acces,
        #[Autowire(env: 'APP_URL')]
        private string $adressePublique,
    ) {
    }

    public function __invoke(EnvoyerCourriel $message): void
    {
        $notification = $this->em->find(Notification::class, $message->notificationId);
        // Accès coupé depuis l'événement : plus rien n'est envoyé (RG-133).
        if (null === $notification || null !== $notification->getCourrielEnvoyeLe() || !$this->acces->estOuvert($notification->getDestinataire())) {
            return;
        }

        try {
            $this->courriels->send($this->composer($notification));
        } catch (\Throwable $erreur) {
            $notification->courrielEchoue($erreur->getMessage());
            $this->em->flush();
            $this->logger->error("Échec de l'envoi du courriel d'une notification.", [
                'notification' => $notification->getId(), 'tentative' => $notification->getCourrielTentatives(), 'exception' => $erreur,
            ]);

            throw $erreur;
        }
        $notification->courrielEnvoye($this->horloge->now());
        $this->em->flush();
    }

    private function composer(Notification $notification): TemplatedEmail
    {
        $destinataire = $notification->getDestinataire();
        $langue = $destinataire->getLangue()->value;

        return (new TemplatedEmail())
            ->to($destinataire->getEmail())
            ->locale($langue)
            ->subject($this->traducteur->trans($this->catalogue->type($notification->getType())->libelle(), locale: $langue))
            ->htmlTemplate('courriels/notification.html.twig')
            ->textTemplate('courriels/notification.txt.twig')
            ->context([
                'cle' => $notification->getCleMessage(),
                'parametres' => $notification->getRemplacements(),
                'lien' => rtrim($this->adressePublique, '/').($notification->getLien() ?? '/notifications'),
            ]);
    }
}
