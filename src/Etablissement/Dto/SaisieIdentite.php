<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Étape « Identité » (docs/07 §3). Les listes sont contrôlées par GestionIdentite. */
final readonly class SaisieIdentite
{
    public function __construct(
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public string $nom = '',
        /** Vide : déduit, si le périmètre n'en permet qu'un (RG-40). */
        public ?int $typeEnseignement = null,
        public ?int $ordre = null,
        public ?int $branche = null,
        /** @var list<int> */
        #[Assert\Count(max: 50, maxMessage: 'referentiel.valeur_inconnue')]
        #[Assert\All([new Assert\Type('int', message: 'referentiel.valeur_inconnue')])]
        public array $natures = [],
        /** Premier statut ; vide à la création : celui par défaut (RG-20). Ensuite, le corrige tant qu'aucun autre ne l'a suivi. */
        #[Assert\Valid]
        public ?SaisieStatut $statut = null,
    ) {
    }
}
