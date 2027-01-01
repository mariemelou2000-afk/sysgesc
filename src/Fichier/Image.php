<?php

declare(strict_types=1);

namespace App\Fichier;

use App\Commun\Memoire;

/**
 * Réécrit une image reçue : redressée, réduite, et sans rien de ce qui l'accompagnait
 * (lieu et appareil de prise de vue, contenu caché) — RG-92 et docs/10 §2.
 */
final readonly class Image
{
    /** Une image occupe environ 5 octets par pixel, deux fois pendant la réduction. */
    private const string MEMOIRE = '384M';
    private const int QUALITE_JPEG = 85;

    /** @return string|null contenu réécrit, ou null si l'image est illisible */
    public static function reecrire(string $chemin, string $mime, int $coteMaximum): ?string
    {
        Memoire::garantir(self::MEMOIRE);
        $image = 'image/png' === $mime ? @imagecreatefrompng($chemin) : @imagecreatefromjpeg($chemin);
        if (false === $image) {
            return null;
        }
        if ('image/jpeg' === $mime) {
            $image = self::redresser($image, $chemin);
        }
        $echelle = $coteMaximum / max(imagesx($image), imagesy($image));
        if ($echelle < 1) {
            $image = imagescale($image, max(1, (int) round(imagesx($image) * $echelle)), max(1, (int) round(imagesy($image) * $echelle)));
            if (false === $image) {
                return null;
            }
        }
        ob_start();
        if ('image/png' === $mime) {
            imagesavealpha($image, true);
            imagepng($image);
        } else {
            imagejpeg($image, null, self::QUALITE_JPEG);
        }

        return ob_get_clean() ?: null;
    }

    /** Recadrée au centre aux dimensions demandées, sans transparence et toujours en JPEG : pour un document à imprimer. */
    public static function recadrer(string $chemin, string $mime, int $largeur, int $hauteur): ?string
    {
        Memoire::garantir(self::MEMOIRE);
        $image = 'image/png' === $mime ? @imagecreatefrompng($chemin) : @imagecreatefromjpeg($chemin);
        $cadre = imagecreatetruecolor(max(1, $largeur), max(1, $hauteur));
        if (false === $image || false === $cadre) {
            return null;
        }
        imagefill($cadre, 0, 0, (int) imagecolorallocate($cadre, 255, 255, 255));
        $echelle = max($largeur / imagesx($image), $hauteur / imagesy($image));
        $prisLargeur = (int) round($largeur / $echelle);
        $prisHauteur = (int) round($hauteur / $echelle);
        imagecopyresampled($cadre, $image, 0, 0, intdiv(imagesx($image) - $prisLargeur, 2), intdiv(imagesy($image) - $prisHauteur, 2), $largeur, $hauteur, $prisLargeur, $prisHauteur);
        ob_start();
        imagejpeg($cadre, null, self::QUALITE_JPEG);

        return ob_get_clean() ?: null;
    }

    /** Un téléphone enregistre souvent la photo couchée, avec le sens à part : on l'applique avant de l'effacer. */
    private static function redresser(\GdImage $image, string $chemin): \GdImage
    {
        $lues = \function_exists('exif_read_data') ? @exif_read_data($chemin) : false;
        $angle = match ($lues['Orientation'] ?? 1) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };

        return 0 === $angle ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
