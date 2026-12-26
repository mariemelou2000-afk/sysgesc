<?php

declare(strict_types=1);

namespace App\Commun\Courriel;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\Mailer\Transport\AbstractTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;

/** Transport « fichier://default » : en développement, les courriels sont écrits dans var/courriels. */
#[When('dev')]
#[AutoconfigureTag('mailer.transport_factory')]
final class FichierTransportFactory extends AbstractTransportFactory
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/courriels')] private readonly string $dossier,
        EventDispatcherInterface $evenements,
    ) {
        parent::__construct($evenements);
    }

    public function create(Dsn $dsn): TransportInterface
    {
        return new FichierTransport($this->dossier, $this->dispatcher);
    }

    /** @return list<string> */
    protected function getSupportedSchemes(): array
    {
        return ['fichier'];
    }
}
