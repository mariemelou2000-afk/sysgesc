<?php

declare(strict_types=1);

namespace App\Import\Lecture;

use App\Commun\Normalisation;
use App\Import\Modele\VersionModele;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX;

/** Lit un classeur .xlsx ou un fichier CSV ligne par ligne, sans jamais le charger en entier ni calculer une formule. */
final readonly class LecteurFichier
{
    public const string XLSX = 'xlsx';
    public const string CSV = 'csv';
    /** Au-delà, les colonnes ne sont pas des données. */
    private const int COLONNES_MAXIMUM = 200;

    public function __construct(private string $chemin, private string $format)
    {
    }

    /** Vide : le fichier ne vient pas du modèle. */
    public function versionModele(): ?int
    {
        foreach ($this->feuilles() as $nom => $lignes) {
            if (VersionModele::FEUILLE === $nom) {
                foreach ($lignes as $cellules) {
                    return VersionModele::SIGNATURE === ($cellules[0] ?? '') && ctype_digit($cellules[1] ?? '') ? (int) $cellules[1] : null;
                }
            }
        }

        return null;
    }

    /**
     * Feuilles dans l'ordre ; les lignes d'une feuille sont numérotées comme dans Excel et se lisent une seule fois.
     *
     * @return iterable<string, iterable<int, list<string>>>
     */
    public function feuilles(): iterable
    {
        $lecteur = $this->ouvrir();
        try {
            foreach ($lecteur->getSheetIterator() as $feuille) {
                // Une erreur de lecture d'une ligne se produit chez l'appelant, hors du « try » d'ici.
                yield $feuille->getName() => (static function () use ($feuille): iterable {
                    $numero = 0;
                    try {
                        foreach ($feuille->getRowIterator() as $ligne) {
                            yield ++$numero => self::textes($ligne);
                        }
                    } catch (OpenSpoutException $erreur) {
                        throw new FichierIllisible($erreur->getMessage(), previous: $erreur);
                    }
                })();
            }
        } catch (OpenSpoutException $erreur) {
            throw new FichierIllisible($erreur->getMessage(), previous: $erreur);
        } finally {
            $lecteur->close();
        }
    }

    /** @return iterable<int, list<string>> lignes d'une feuille, d'après son rang */
    public function lignes(int $rang): iterable
    {
        $courant = 0;
        foreach ($this->feuilles() as $lignes) {
            if ($courant++ === $rang) {
                yield from $lignes;

                return;
            }
        }
    }

    /** @return ReaderInterface<XLSX\SheetIterator>|ReaderInterface<CSV\SheetIterator> */
    private function ouvrir(): ReaderInterface
    {
        if (self::XLSX === $this->format) {
            $options = new XLSX\Options();
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true; // Les numéros de ligne restent ceux d'Excel.
            $lecteur = new XLSX\Reader($options);
        } else {
            $debut = (string) file_get_contents($this->chemin, length: 65_536);
            $options = new CSV\Options();
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $premiere = strtok($debut, "\r\n") ?: '';
            $separateurs = array_map(static fn (string $s): int => substr_count($premiere, $s), [';' => ';', ',' => ',', "\t" => "\t"]);
            arsort($separateurs);
            $options->FIELD_DELIMITER = (string) array_key_first($separateurs);
            // L'encodage est réparé cellule par cellule : le fichier est lu octet par octet.
            $lecteur = new CSV\Reader($options);
        }
        try {
            $lecteur->open($this->chemin);
        } catch (OpenSpoutException $erreur) {
            throw new FichierIllisible($erreur->getMessage(), previous: $erreur);
        }

        return $lecteur;
    }

    /** @return list<string> */
    private static function textes(Row $ligne): array
    {
        $textes = array_map(static fn (Cell $c): string => Normalisation::reparer(self::texte($c)), \array_slice(array_values($ligne->getCells()), 0, self::COLONNES_MAXIMUM));
        while ([] !== $textes && '' === end($textes)) {
            array_pop($textes);
        }

        return $textes;
    }

    private static function texte(Cell $cellule): string
    {
        // Valeur enregistrée par Excel : la formule elle-même n'est jamais évaluée. Sans valeur, c'est un texte qui commence par « = ».
        $valeur = $cellule instanceof Cell\FormulaCell ? $cellule->getComputedValue() ?? $cellule->getValue() : $cellule->getValue();

        return match (true) {
            $cellule instanceof Cell\ErrorCell => '',
            $valeur instanceof \DateTimeInterface => $valeur->format('d/m/Y'),
            \is_bool($valeur) => $valeur ? '1' : '0',
            // Un numéro de téléphone est souvent enregistré comme un nombre.
            \is_float($valeur) && floor($valeur) === $valeur && abs($valeur) < 1e15 => \sprintf('%.0f', $valeur),
            \is_scalar($valeur) => (string) $valeur,
            default => '',
        };
    }
}
