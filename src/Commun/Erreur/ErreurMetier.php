<?php

declare(strict_types=1);

namespace App\Commun\Erreur;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Refus d'une règle de gestion : le message est une clé de traduction avec ses paramètres. */
final class ErreurMetier extends \DomainException implements HttpExceptionInterface
{
    /**
     * @param array<string, string|int> $parametres noms sans délimiteur : « nom » remplace « %nom% »
     */
    public function __construct(
        public readonly string $cle,
        public readonly array $parametres = [],
        private readonly int $statut = 422,
    ) {
        parent::__construct($cle);
    }

    public function getStatusCode(): int
    {
        return $this->statut;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [];
    }
}
