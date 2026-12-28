<?php

declare(strict_types=1);

namespace App\Commun\Export;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

final readonly class FichierExcel
{
    /** Écrit les lignes une à une : la mémoire ne dépend pas de leur nombre. Un texte ne devient jamais une formule. */
    public static function ecrire(string $chemin, Feuille ...$feuilles): void
    {
        $options = new Options();
        $options->DEFAULT_COLUMN_WIDTH = 22;
        $classeur = new Writer($options);
        $classeur->openToFile($chemin);
        $gras = (new Style())->setFontBold();
        $jour = (new Style())->setFormat('dd/mm/yyyy');
        foreach (array_values($feuilles) as $rang => $feuille) {
            $page = 0 === $rang ? $classeur->getCurrentSheet() : $classeur->addNewSheetAndMakeItCurrent();
            $page->setName($feuille->nom)->setSheetView((new SheetView())->setFreezeRow(2));
            $classeur->addRow(new Row(array_map(static fn (string $e): Cell => new Cell\StringCell($e, null), $feuille->entetes), $gras));
            foreach ($feuille->lignes as $ligne) {
                $classeur->addRow(new Row(array_map(static fn (string|int|float|\DateTimeInterface|null $v): Cell => match (true) {
                    null === $v => new Cell\EmptyCell(null, null),
                    \is_string($v) => new Cell\StringCell($v, null),
                    $v instanceof \DateTimeInterface => new Cell\DateTimeCell($v, $jour),
                    default => new Cell\NumericCell($v, null),
                }, $ligne)));
            }
        }
        $classeur->close();
    }

    /** Un petit export, sans garder de fichier. */
    public static function reponse(string $nom, Feuille ...$feuilles): BinaryFileResponse
    {
        $chemin = self::temporaire();
        self::ecrire($chemin, ...$feuilles);

        return self::servir($chemin, $nom);
    }

    /** Classeur construit en mémoire, avec ses listes déroulantes. */
    public static function envoyer(Spreadsheet $classeur, string $nom): BinaryFileResponse
    {
        $chemin = self::temporaire();
        // Une liste déroulante citée ailleurs n'est pas une formule à calculer.
        (new Xlsx($classeur))->setPreCalculateFormulas(false)->save($chemin);
        $classeur->disconnectWorksheets();

        return self::servir($chemin, $nom);
    }

    private static function temporaire(): string
    {
        return tempnam(sys_get_temp_dir(), 'export') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
    }

    private static function servir(string $chemin, string $nom): BinaryFileResponse
    {
        return (new BinaryFileResponse($chemin, headers: [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom),
            'Cache-Control' => 'private, no-store',
        ], public: false))->deleteFileAfterSend();
    }
}
