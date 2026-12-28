<?php

declare(strict_types=1);

namespace App\Commun\Export;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Fichier CSV lisible directement dans Excel : UTF-8 avec BOM, formules neutralisées. */
final readonly class FichierCsv
{
    /**
     * @param list<string>                                             $entetes
     * @param iterable<list<string|int|float|\DateTimeInterface|null>> $lignes
     */
    public static function reponse(string $nom, array $entetes, iterable $lignes, string $separateur = ';'): Response
    {
        $flux = fopen('php://temp', 'r+') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
        self::remplir($flux, $entetes, $lignes, $separateur);
        rewind($flux);
        $contenu = (string) stream_get_contents($flux);
        fclose($flux);

        return new Response($contenu, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param list<string>                                             $entetes
     * @param iterable<list<string|int|float|\DateTimeInterface|null>> $lignes     dates en AAAA-MM-JJ
     * @param string                                                   $separateur celui qu'Excel attend dans la langue du fichier
     */
    public static function ecrire(string $chemin, array $entetes, iterable $lignes, string $separateur): void
    {
        $flux = fopen($chemin, 'w') ?: throw new \RuntimeException("Écriture impossible : $chemin");
        self::remplir($flux, $entetes, $lignes, $separateur);
        fclose($flux);
    }

    /**
     * @param resource                                                 $flux
     * @param list<string>                                             $entetes
     * @param iterable<list<string|int|float|\DateTimeInterface|null>> $lignes
     */
    private static function remplir($flux, array $entetes, iterable $lignes, string $separateur): void
    {
        fwrite($flux, "\u{FEFF}");
        fputcsv($flux, $entetes, $separateur, escape: '', eol: "\r\n");
        foreach ($lignes as $ligne) {
            fputcsv($flux, array_map(static fn (string|int|float|\DateTimeInterface|null $v): string => match (true) {
                $v instanceof \DateTimeInterface => $v->format('Y-m-d'),
                \is_string($v) => self::neutraliser($v),
                // Là où Excel sépare par un point-virgule, il lit « 1.001 » comme mille un.
                \is_float($v) && ';' === $separateur => str_replace('.', ',', (string) $v),
                default => (string) $v,
            }, $ligne), $separateur, escape: '', eol: "\r\n");
        }
    }

    /** Un tableur exécuterait une cellule commençant par l'un de ces caractères : l'apostrophe en fait du texte. */
    private static function neutraliser(string $cellule): string
    {
        return 1 === preg_match('/^[=+\-@\t\r\n]/', $cellule) ? "'".$cellule : $cellule;
    }
}
