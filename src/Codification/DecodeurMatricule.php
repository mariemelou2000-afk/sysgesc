<?php

declare(strict_types=1);

namespace App\Codification;

/**
 * Découpe un matricule et rapproche chaque bloc des codes en vigueur (docs/06 §6, US-051).
 * Les codes sont lus une fois, par CodesMatricule : un décodeur sert pour tout un paquet de lignes.
 */
final readonly class DecodeurMatricule
{
    private const int LOCALISATION = 3;
    /** Ordre, juste après la localisation. */
    private const int DEBUT_TYPE = 4;
    /** Sous-système (1), mode (1), cycles (2), numéro (4), année (3). */
    private const int FIN = 11;
    /** Caractères que l'on confond sur un scan (referentiels/README.md, point 1). */
    private const array CONFONDUS = ['I', '1', 'l'];

    /** @param array<string, array<array-key, list<array<string, mixed>>>> $codes bloc => code => éléments, comme dans l'instantané */
    public function __construct(private array $codes)
    {
    }

    public function decoder(string $matricule): MatriculeDecode
    {
        if (\strlen($matricule) <= self::DEBUT_TYPE + self::FIN || 1 !== preg_match('/^[\x21-\x7E]+$/', $matricule)) {
            return new MatriculeDecode($matricule, [], [], [MatriculeDecode::LONGUEUR], null, null, null);
        }
        $fin = substr($matricule, -self::FIN);
        $lus = [
            BlocMatricule::Localisation->value => substr($matricule, 0, self::LOCALISATION),
            BlocMatricule::Ordre->value => $matricule[self::LOCALISATION],
            BlocMatricule::Type->value => substr($matricule, self::DEBUT_TYPE, -self::FIN),
            BlocMatricule::SousSysteme->value => $fin[0],
            BlocMatricule::Mode->value => $fin[1],
            BlocMatricule::Cycles->value => substr($fin, 2, 2),
        ];
        $elements = $inconnus = [];
        foreach ($lus as $bloc => $code) {
            $elements[$bloc] = $this->codes[$bloc][$code] ?? [];
            if ([] === $elements[$bloc]) {
                $inconnus[] = $bloc;
            }
        }
        $numero = self::numero(substr($fin, 4, 4));
        $annee = self::annee(substr($fin, 8));
        if (null === $numero) {
            $inconnus[] = MatriculeDecode::NUMERO;
        }
        if (null === $annee) {
            $inconnus[] = MatriculeDecode::ANNEE;
        }

        return new MatriculeDecode($matricule, $lus, $elements, $inconnus, $numero, $annee, [] === $inconnus ? null : $this->suggerer($lus, substr($fin, 4, 4), substr($fin, 8)));
    }

    /** 0000 n'est pas un numéro attribué. */
    private static function numero(string $code): ?int
    {
        return ctype_digit($code) && (int) $code > 0 ? (int) $code : null;
    }

    /** Inverse de ComposantesMatricule::codeAnnee(). */
    private static function annee(string $code): ?int
    {
        return ctype_digit($code) ? ((int) $code[0] + 19) * 100 + (int) substr($code, 1) : null;
    }

    /**
     * Une seule correction possible pour chaque bloc fautif, sinon aucune proposition.
     *
     * @param array<string, string> $lus
     */
    private function suggerer(array $lus, string $numero, string $annee): ?string
    {
        $corrige = '';
        foreach ($lus as $bloc => $code) {
            $possibles = isset($this->codes[$bloc][$code]) ? [$code] : array_values(array_filter(self::variantes($code), fn (string $v): bool => isset($this->codes[$bloc][$v])));
            if (1 !== \count($possibles)) {
                return null;
            }
            $corrige .= $possibles[0];
        }
        [$numero, $annee] = str_replace(['I', 'l'], '1', [$numero, $annee]);

        return null === self::numero($numero) || null === self::annee($annee) ? null : $corrige.$numero.$annee;
    }

    /** @return list<string> le code en majuscules, avec chaque combinaison de I et de 1 */
    private static function variantes(string $code): array
    {
        $variantes = [''];
        foreach (str_split($code) as $caractere) {
            $choix = \in_array($caractere, [...self::CONFONDUS, 'i'], true) ? ['I', '1'] : [strtoupper($caractere)];
            $variantes = array_merge(...array_map(static fn (string $debut): array => array_map(static fn (string $c): string => $debut.$c, $choix), $variantes));
        }

        return $variantes;
    }
}
