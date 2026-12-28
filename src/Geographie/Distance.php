<?php

declare(strict_types=1);

namespace App\Geographie;

/** Distance à vol d'oiseau, formule de Haversine (RG-104). La base applique la même : App\Commun\Dql\DistanceMetres. */
final readonly class Distance
{
    public const float RAYON_TERRE_M = 6_371_008.8;

    /** Au mètre : un point exactement sur un rayon donné en est. */
    public static function metres(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): int
    {
        $a = sin(deg2rad($latitudeB - $latitudeA) / 2) ** 2
            + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin(deg2rad($longitudeB - $longitudeA) / 2) ** 2;

        return (int) round(2 * self::RAYON_TERRE_M * asin(min(1.0, sqrt($a))));
    }

    /**
     * Rectangle qui contient le cercle : la base écarte d'abord par index, puis calcule la distance exacte.
     *
     * @return array{sud: float, nord: float, ouest: float, est: float}
     */
    public static function rectangle(float $latitude, float $longitude, int $rayonM): array
    {
        // Une petite marge : l'arrondi au mètre ne doit perdre aucun point.
        $angle = rad2deg(($rayonM + 1) / self::RAYON_TERRE_M);
        $largeur = $angle / max(0.01, cos(deg2rad(min(89.0, abs($latitude) + $angle))));

        return ['sud' => $latitude - $angle, 'nord' => $latitude + $angle, 'ouest' => $longitude - $largeur, 'est' => $longitude + $largeur];
    }
}
