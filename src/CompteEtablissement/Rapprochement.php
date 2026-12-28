<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Normalisation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Compare ce que la personne saisit au dossier : accents, casse et ponctuation ignorés, une faute de frappe tolérée (docs/14 §3). */
final readonly class Rapprochement
{
    /**
     * @param list<string> $motsUsuels
     * @param list<string> $civilites
     */
    public function __construct(
        #[Autowire(param: 'app.inscription.mots_usuels')]
        private array $motsUsuels,
        #[Autowire(param: 'app.inscription.civilites')]
        private array $civilites,
    ) {
    }

    /** Casse et espaces ignorés, rien d'autre : le matricule doit être exact. */
    public static function matricule(string $saisi): string
    {
        return mb_strtoupper((string) preg_replace('/[\s\p{Zs}]+/u', '', $saisi));
    }

    /** « Lycée de Mbalmayo » et « LYCEE MBALMAYO » désignent le même établissement. */
    public function nom(string $saisi, string $attendu): bool
    {
        [$a, $b] = [Normalisation::ordinaux(Normalisation::cle($saisi)), Normalisation::ordinaux(Normalisation::cle($attendu))];
        if (self::proche($a, $b)) {
            return true;
        }
        [$a, $b] = [self::sans($a, $this->motsUsuels), self::sans($b, $this->motsUsuels)];

        return [] !== $a && [] !== $b && self::proche(implode(' ', $a), implode(' ', $b));
    }

    /** Les mêmes mots, dans n'importe quel ordre. */
    public function personne(string $saisi, string $attendu): bool
    {
        [$a, $b] = [self::sans(Normalisation::cle($saisi), $this->civilites), self::sans(Normalisation::cle($attendu), $this->civilites)];
        if ([] === $a || [] === $b) {
            return false;
        }
        if (self::proche(implode(' ', $a), implode(' ', $b))) {
            return true;
        }
        foreach ($a as $rang => $mot) {
            $trouve = array_search($mot, $b, true);
            if (false !== $trouve) {
                unset($a[$rang], $b[$trouve]);
            }
        }

        return [] === $a && [] === $b || (1 === \count($a) && 1 === \count($b) && self::proche(implode('', $a), implode('', $b)));
    }

    /** « N° 123/A/MINESEC » et « arrêté no 123 a minesec » sont la même référence ; aucune faute n'est admise. */
    public function reference(string $saisie, string $attendue): bool
    {
        $a = self::referenceReduite($saisie);

        return '' !== $a && $a === self::referenceReduite($attendue);
    }

    private static function referenceReduite(string $reference): string
    {
        $cle = Normalisation::cle($reference);
        $cle = (string) preg_replace('/^(?:ARRETE|DECISION|DECRET|ORDER|DECREE) /', '', $cle);
        $cle = (string) preg_replace('/^(?:N|NO|NUMERO|NUMBER) ?(?=\d)/', '', $cle);

        return str_replace(' ', '', $cle);
    }

    /**
     * @param list<string> $ignores
     *
     * @return list<string>
     */
    private static function sans(string $cle, array $ignores): array
    {
        return array_values(array_diff(explode(' ', $cle), $ignores, ['']));
    }

    /** Une lettre en trop, en moins, changée, ou deux voisines inversées ; pas sur un mot trop court pour en juger. */
    private static function proche(string $a, string $b): bool
    {
        if ($a === $b) {
            return '' !== $a;
        }
        if (min(\strlen($a), \strlen($b)) < 4) {
            return false;
        }
        if (levenshtein($a, $b) <= 1) {
            return true;
        }
        if (\strlen($a) !== \strlen($b)) {
            return false;
        }
        $debut = strspn($a ^ $b, "\0");
        $inverse = $a;
        [$inverse[$debut], $inverse[$debut + 1]] = [$a[$debut + 1] ?? '', $a[$debut]];

        return $inverse === $b;
    }
}
