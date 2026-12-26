<?php

declare(strict_types=1);

namespace App\Commun\Courriel;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/** N'envoie rien : écrit chaque courriel dans un fichier à ouvrir avec le navigateur. */
#[Exclude]
final class FichierTransport extends AbstractTransport
{
    public function __construct(private readonly string $dossier, ?EventDispatcherInterface $evenements)
    {
        // Les événements rendent le gabarit et ajoutent l'expéditeur.
        parent::__construct($evenements);
    }

    public function __toString(): string
    {
        return 'fichier://default';
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $html = $original instanceof Email ? $original->getHtmlBody() : null;
        $nom = \sprintf('%s/%s-%s', $this->dossier, date('Ymd-His'), bin2hex(random_bytes(3)));

        \is_string($html)
            ? (new Filesystem())->dumpFile($nom.'.html', $html)
            : (new Filesystem())->dumpFile($nom.'.eml', $message->toString());
    }
}
