<?php

declare(strict_types=1);

namespace App\Recherche\Requete;

/** Doctrine refuse deux fois le même alias dans une requête : chaque sous-requête du catalogue reçoit les siens. */
final readonly class Alias
{
    private const string MOTIF = <<<'MOTIF'
        /\((?:SELECT\b)?|\)|'[^']*'|\b(FROM [\w\\]+ |JOIN )(?:(x[a-z]?)(\.\w+ ))?(x[a-z]?)\b|(?<![.:\w\\])x[a-z]?\b/
        MOTIF;

    /** Renomme les alias « x », « xa »… ; chacun vaut dans la sous-requête qui le déclare et dans celles qu'elle contient. */
    public static function uniques(string $dql, string $prefixe): string
    {
        if (false === preg_match_all(self::MOTIF, $dql, $jetons, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL)) {
            throw new \LogicException('Expression illisible.');
        }
        // Une sous-requête cite ses alias avant de les déclarer : il faut d'abord relever les déclarations.
        $pile = [0];
        $parents = $noms = $portees = [];
        $nombre = 0;
        foreach ($jetons as $rang => $jeton) {
            $texte = (string) $jeton[0][0];
            if ('(' === $texte[0]) {
                $portee = $pile[array_key_last($pile)] ?? 0;
                if ('(' !== $texte) {
                    $parents[$rang + 1] = $portee;
                    $portee = $rang + 1;
                }
                $pile[] = $portee;
            } elseif (')' === $texte) {
                array_pop($pile);
            }
            $portees[$rang] = $pile[array_key_last($pile)] ?? 0;
            if (null !== ($jeton[4][0] ?? null)) {
                $noms[$portees[$rang]][$jeton[4][0]] = $prefixe.++$nombre;
            }
        }
        $trouver = static function (string $alias, int $portee) use ($noms, $parents): string {
            while (!isset($noms[$portee][$alias])) {
                $portee = $parents[$portee] ?? throw new \LogicException("Alias non déclaré : $alias");
            }

            return $noms[$portee][$alias];
        };

        $resultat = '';
        $position = 0;
        foreach ($jetons as $rang => $jeton) {
            $texte = (string) $jeton[0][0];
            $resultat .= substr($dql, $position, $jeton[0][1] - $position);
            $position = $jeton[0][1] + \strlen($texte);
            $resultat .= match (true) {
                null !== ($jeton[4][0] ?? null) => $jeton[1][0].(null === $jeton[2][0] ? '' : $trouver($jeton[2][0], $portees[$rang]).$jeton[3][0]).$trouver($jeton[4][0], $portees[$rang]),
                'x' === $texte[0] => $trouver($texte, $portees[$rang]),
                default => $texte,
            };
        }

        return $resultat.substr($dql, $position);
    }
}
