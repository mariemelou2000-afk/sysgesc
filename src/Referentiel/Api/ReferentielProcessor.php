<?php

declare(strict_types=1);

namespace App\Referentiel\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Referentiel\Catalogue\Catalogue;
use App\Referentiel\Dto\Deplacement;
use App\Referentiel\Dto\ElementListe;
use App\Referentiel\Dto\SaisieElement;
use App\Referentiel\GestionReferentiels;
use App\Referentiel\LectureReferentiels;

/** @implements ProcessorInterface<mixed, ElementListe|null> */
final readonly class ReferentielProcessor implements ProcessorInterface
{
    public function __construct(
        private Catalogue $catalogue,
        private LectureReferentiels $lecture,
        private GestionReferentiels $gestion,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?ElementListe
    {
        $liste = $this->catalogue->liste(Variables::liste($uriVariables));
        if (RessourceReferentiel::CREER === $operation->getName()) {
            \assert($data instanceof SaisieElement);

            return $this->lecture->presenter($liste, [$this->gestion->creer($liste, $data)])[0];
        }

        $element = $this->lecture->trouver($liste, Variables::id($uriVariables));
        if ($data instanceof SaisieElement) {
            $this->gestion->modifier($liste, $element, $data);

            return $this->lecture->presenter($liste, [$element])[0];
        }
        if ($data instanceof Deplacement) {
            $this->gestion->deplacer($liste, $element, 'haut' === $data->sens);
        } elseif (RessourceReferentiel::SUPPRIMER === $operation->getName()) {
            $this->gestion->supprimer($liste, $element);
        }

        return null;
    }
}
