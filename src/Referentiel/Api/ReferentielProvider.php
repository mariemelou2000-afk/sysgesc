<?php

declare(strict_types=1);

namespace App\Referentiel\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Referentiel\Catalogue\Catalogue;
use App\Referentiel\LectureReferentiels;
use Symfony\Component\HttpFoundation\Request;

/** @implements ProviderInterface<object> */
final readonly class ReferentielProvider implements ProviderInterface
{
    public function __construct(
        private Catalogue $catalogue,
        private LectureReferentiels $lecture,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if (RessourceReferentiel::LISTES === $operation->getName()) {
            return array_map($this->lecture->decrire(...), $this->catalogue->toutes());
        }

        $liste = $this->catalogue->liste(Variables::liste($uriVariables));
        $requete = $context['request'] ?? null;

        return match ($operation->getName()) {
            RessourceReferentiel::PAGE => $this->lecture->page($liste, $requete instanceof Request ? $requete->query->all() : []),
            RessourceReferentiel::CHOIX => $this->lecture->choix($liste),
            RessourceReferentiel::ELEMENT => $this->lecture->presenter($liste, [$this->lecture->trouver($liste, Variables::id($uriVariables))])[0],
            default => null,
        };
    }
}
