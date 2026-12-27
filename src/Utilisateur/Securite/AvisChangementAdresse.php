<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Utilisateur\Entity\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Prévient l'ancienne adresse d'un compte. Notifier ne convient pas : il écrit à l'adresse actuelle.
 * La nouvelle adresse n'est pas citée : l'ancienne était peut-être une erreur, donc celle d'un inconnu.
 */
final readonly class AvisChangementAdresse
{
    public function __construct(
        private MailerInterface $courriels,
        private TranslatorInterface $traducteur,
        private LoggerInterface $logger,
    ) {
    }

    /** Un échec est journalisé sans bloquer : le changement est déjà enregistré. */
    public function envoyer(Utilisateur $compte, string $ancienneAdresse): void
    {
        $langue = $compte->getLangue()->value;
        try {
            $this->courriels->send((new TemplatedEmail())
                ->to($ancienneAdresse)
                ->locale($langue)
                ->subject($this->traducteur->trans('courriel.adresse_changee.objet', locale: $langue))
                ->htmlTemplate('courriels/adresse_changee.html.twig')
                ->textTemplate('courriels/adresse_changee.txt.twig'));
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error("Échec de l'avis de changement d'adresse.", ['exception' => $erreur, 'utilisateur' => $compte->getId()]);
        }
    }
}
