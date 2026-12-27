<?php

declare(strict_types=1);

namespace App\Referentiel\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Referentiel\Catalogue\Catalogue;
use App\Referentiel\Catalogue\Definition;
use App\Referentiel\LectureReferentiels;
use App\Referentiel\LimiteCourante;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

/** @implements ProviderInterface<object> */
final readonly class ReferentielProvider implements ProviderInterface
{
    public function __construct(
        private Catalogue $catalogue,
        private LectureReferentiels $lecture,
        private LimiteCourante $limites,
        private Security $securite,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $compte = $this->securite->getUser();
        $limite = $this->limites->pour($compte instanceof Utilisateur ? $compte : null);
        if (RessourceReferentiel::LISTES === $operation->getName()) {
            $listes = null === $limite ? $this->catalogue->toutes() : array_map($this->catalogue->liste(...), $limite->listesGerees());

            return array_map(fn (Definition $liste) => $this->lecture->decrire($liste->limitee($limite)), $listes);
        }

        $liste = $this->catalogue->liste(Variables::liste($uriVariables))->limitee($limite);
        $requete = $context['request'] ?? null;

        return match ($operation->getName()) {
            RessourceReferentiel::PAGE => $this->lecture->page($liste, $requete instanceof Request ? $requete->query->all() : []),
            RessourceReferentiel::CHOIX => $this->lecture->choix($liste),
            RessourceReferentiel::ELEMENT => $this->lecture->presenter($liste, [$this->lecture->trouver($liste, Variables::id($uriVariables))])[0],
            default => null,
        };
    }
}
