<?php

declare(strict_types=1);

namespace App\Commun\Export;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Fichier CSV lisible directement dans Excel : UTF-8 avec BOM, point-virgule, formules neutralisées. */
final readonly class FichierCsv
{
    /**
     * @param list<string>           $entetes
     * @param iterable<list<string>> $lignes
     */
    public static function reponse(string $nom, array $entetes, iterable $lignes): Response
    {
        $flux = fopen('php://temp', 'r+') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
        fwrite($flux, "\u{FEFF}");
        self::ecrire($flux, $entetes);
        foreach ($lignes as $ligne) {
            self::ecrire($flux, $ligne);
        }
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
     * @param resource     $flux
     * @param list<string> $cellules
     */
    private static function ecrire($flux, array $cellules): void
    {
        fputcsv($flux, array_map(self::neutraliser(...), $cellules), ';', escape: '', eol: "\r\n");
    }

    /** Un tableur exécuterait une cellule commençant par l'un de ces caractères : l'apostrophe en fait du texte. */
    private static function neutraliser(string $cellule): string
    {
        return 1 === preg_match('/^[=+\-@\t\r\n]/', $cellule) ? "'".$cellule : $cellule;
    }
}
