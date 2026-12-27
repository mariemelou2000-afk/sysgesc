<?php

declare(strict_types=1);

namespace App\Commun\Export;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Classeur d'une feuille. Tout est écrit comme du texte : aucune saisie ne devient une formule. */
final readonly class FichierExcel
{
    /** Le classeur est construit en mémoire : environ 90 Mo pour 5 000 lignes de 18 colonnes. */
    private const string MEMOIRE = '256M';

    /**
     * @param list<string>           $entetes
     * @param iterable<list<string>> $lignes
     */
    public static function reponse(string $nom, array $entetes, iterable $lignes): BinaryFileResponse
    {
        $limite = ini_parse_quantity((string) \ini_get('memory_limit'));
        if ($limite > 0 && $limite < ini_parse_quantity(self::MEMOIRE)) {
            ini_set('memory_limit', self::MEMOIRE);
        }

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $rang = 0;
        foreach ((static function () use ($entetes, $lignes) {
            yield $entetes;
            yield from $lignes;
        })() as $ligne) {
            ++$rang;
            foreach ($ligne as $colonne => $valeur) {
                if ('' !== $valeur) {
                    $feuille->setCellValueExplicit([$colonne + 1, $rang], $valeur, DataType::TYPE_STRING);
                }
            }
        }
        $feuille->getStyle('1:1')->getFont()->setBold(true);
        $feuille->freezePane('A2');
        $feuille->getDefaultColumnDimension()->setWidth(22);

        $chemin = tempnam(sys_get_temp_dir(), 'export') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
        (new Xlsx($classeur))->save($chemin);
        $classeur->disconnectWorksheets();

        return (new BinaryFileResponse($chemin, headers: [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom),
            'Cache-Control' => 'private, no-store',
        ], public: false))->deleteFileAfterSend();
    }
}
