<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PositionGps;
use App\Utilisateur\Entity\Utilisateur;

/** Ce qui existe déjà autour des lignes d'un paquet, lu en quelques requêtes plutôt que ligne par ligne. */
final class Paquet
{
    /** @var array<class-string, array<string, int>> identifiants déjà cherchés, par code */
    public array $ids = [];

    /**
     * @param array<string, Etablissement>                         $existants  par matricule en majuscules
     * @param array<string, true>                                  $doublons   matricules présents plusieurs fois dans le fichier
     * @param array<int, true>                                     $numeros    numéros d'ordre déjà pris
     * @param array<string, array{nom: string, matricule: string}> $homonymes  par empreinte du nom et de l'arrondissement
     * @param array<int, list<Acte>>                               $actes      par établissement
     * @param array<int, Fondateur>                                $fondateurs
     * @param array<int, list<ChefEtablissement>>                  $chefs
     * @param array<string, Etablissement>                         $corriges   par ancien matricule, remplacé depuis par une correction
     * @param array<int, true>                                     $attestes   établissements qui ont une attestation : leur RN est définitif
     * @param array<int, PositionGps>                              $positions  en attente de validation
     * @param array<int, list<ClasseOuverte>>                      $classes
     */
    public function __construct(
        public readonly int $lot,
        public readonly Utilisateur $auteur,
        public readonly \DateTimeImmutable $maintenant,
        public readonly \DateTimeImmutable $aujourdhui,
        public readonly array $existants,
        public readonly array $doublons,
        public array $numeros,
        public array $homonymes,
        public readonly array $actes,
        public readonly array $fondateurs,
        public readonly array $chefs,
        public readonly array $corriges,
        public readonly array $attestes,
        public readonly array $positions,
        public readonly array $classes,
    ) {
    }

    /** La base ne distingue pas les majuscules dans un matricule. */
    public static function cle(string $matricule): string
    {
        return mb_strtoupper($matricule);
    }
}
