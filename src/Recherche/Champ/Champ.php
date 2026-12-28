<?php

declare(strict_types=1);

namespace App\Recherche\Champ;

use App\Acces\Permission;
use App\Recherche\Operateur;
use App\Recherche\TypeFiltre;

/**
 * Ce qu'un filtre compare, écrit en DQL. Les textes viennent tous du code : jamais du client ni de la base (RG-102).
 * Dans la requête, l'établissement est « e », son arrondissement « a », son département « d » et son ordre « o » ;
 * les alias qui commencent par « x » sont renommés à chaque emploi.
 */
final readonly class Champ
{
    public const string FIXE = 'fixe';

    /** @var non-empty-list<Operateur> */
    public array $operateurs;

    /**
     * @param string                         $expression valeur comparée ; pour BOOLEEN, la condition du « oui »
     * @param string|null                    $relation   lignes liées, « Classe x WHERE … » : le filtre porte sur au moins l'une d'elles
     * @param string|null                    $liste      table des valeurs, « liste_diverse:NOM », ou liste fixe de Valeurs
     * @param string|null                    $renseigne  condition, posée dans la relation s'il y en a une ; absente : l'expression n'est pas vide
     * @param non-empty-list<Operateur>|null $operateurs ceux du type par défaut
     * @param bool                           $lien       l'expression est un élément de la liste, et non son code
     * @param bool                           $horodate   date avec heure, gardée en UTC
     * @param array<string, string>|null     $cas        valeur => condition, quand chaque valeur a la sienne
     */
    public function __construct(
        public string $code,
        public string $groupe,
        public TypeFiltre $type,
        public string $expression,
        public ?string $relation = null,
        public ?string $liste = null,
        public ?Permission $permission = null,
        public ?string $renseigne = null,
        ?array $operateurs = null,
        public bool $lien = false,
        public bool $horodate = false,
        public ?array $cas = null,
        public string $source = self::FIXE,
    ) {
        $this->operateurs = $operateurs ?? $type->operateurs();
    }

    /** La condition, vraie pour au moins une ligne liée quand le filtre porte sur une relation. */
    public function portant(string $condition): string
    {
        return null === $this->relation ? $condition : "EXISTS (SELECT x.id FROM $this->relation AND ($condition))";
    }

    public function rempli(): string
    {
        return $this->portant($this->renseigne ?? "$this->expression IS NOT NULL");
    }
}
