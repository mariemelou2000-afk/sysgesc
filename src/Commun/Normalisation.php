<?php

declare(strict_types=1);

namespace App\Commun;

/** Textes venus d'un fichier : encodage réparé, et forme réduite qui sert seulement à comparer (docs/08 §4). */
final readonly class Normalisation
{
    /** Caractère perdu : la lettre d'origine ne se retrouve plus. */
    public const string PERDU = "\u{FFFD}";
    /** Dans une clé, à la place d'un ou plusieurs caractères perdus. */
    public const string JOKER = '?';

    /** Octets que Windows affiche autrement que leur code ; les autres, de 80 à FF, gardent leur code. */
    private const array WINDOWS = [
        0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84, 0x2026 => 0x85, 0x2020 => 0x86, 0x2021 => 0x87, 0x02C6 => 0x88, 0x2030 => 0x89,
        0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C, 0x017D => 0x8E, 0x2018 => 0x91, 0x2019 => 0x92, 0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95,
        0x2013 => 0x96, 0x2014 => 0x97, 0x02DC => 0x98, 0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B, 0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
    ];
    /** Suite d'un caractère UTF-8, relue comme du Windows-1252. */
    private const string SUITE = '[\x{80}-\x{BF}\x{20AC}\x{201A}\x{192}\x{201E}\x{2026}\x{2020}\x{2021}\x{2C6}\x{2030}\x{160}\x{2039}\x{152}\x{17D}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2013}\x{2014}\x{2DC}\x{2122}\x{161}\x{203A}\x{153}\x{17E}\x{178}]';
    private const string ORDINAL = '/(?<![A-Z0-9])(\d{1,2}) ?(?:ERE|ER|EME|IEME|E|NDE|ND|ST|RD|TH)?(?![A-Z0-9])/';

    /** « Ã©cole » redevient « école » ; les espaces superflus sont retirés. */
    public static function reparer(string $texte): string
    {
        if (!mb_check_encoding($texte, 'UTF-8')) {
            $texte = mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
        }
        // Un fichier converti plusieurs fois l'est par couches.
        for ($couche = 0; $couche < 3; ++$couche) {
            $repare = (string) preg_replace_callback(
                '/[\x{C2}-\x{DF}]'.self::SUITE.'|[\x{E0}-\x{EF}]'.self::SUITE.'{2}|[\x{F0}-\x{F4}]'.self::SUITE.'{3}/u',
                static function (array $trouve): string {
                    $octets = implode('', array_map(static fn (string $c): string => \chr(self::WINDOWS[mb_ord($c)] ?? mb_ord($c)), mb_str_split($trouve[0])));

                    return mb_check_encoding($octets, 'UTF-8') ? $octets : $trouve[0];
                },
                $texte,
            );
            // « à » s'écrit « Ã » suivi d'une espace insécable, souvent devenue une espace ordinaire.
            $repare = str_replace('Ã ', 'à', $repare);
            if ($repare === $texte) {
                break;
            }
            $texte = $repare;
        }

        return trim((string) preg_replace('/[\s\p{Zs}\p{Cc}\x{200B}\x{FEFF}]+/u', ' ', $texte));
    }

    public static function estAbime(string $texte): bool
    {
        return str_contains($texte, self::PERDU);
    }

    /** Majuscules, sans accent, tiret, apostrophe ni espace double. */
    public static function cle(string $texte): string
    {
        $texte = (string) preg_replace('/\x{FFFD}+/u', self::JOKER, self::reparer($texte));
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $texte);

        return trim((string) preg_replace('/[^A-Z0-9?]+/', ' ', strtoupper(false === $ascii ? $texte : $ascii)));
    }

    /** « DOUALA 3E » et « DOUALA III » ont la même forme. */
    public static function ordinaux(string $cle): string
    {
        return (string) preg_replace_callback(self::ORDINAL, static fn (array $t): string => self::romain((int) $t[1]), $cle);
    }

    private static function romain(int $nombre): string
    {
        $romain = '';
        foreach (['L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $chiffres => $valeur) {
            while ($nombre >= $valeur) {
                $romain .= $chiffres;
                $nombre -= $valeur;
            }
        }

        return $romain;
    }
}
