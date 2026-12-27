<?php

declare(strict_types=1);

namespace App\Referentiel\Chargement;

use App\Commun\Erreur\ErreurMetier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Lit les fichiers de referentiels/ : UTF-8, virgule, première ligne d'en-têtes. */
final readonly class LecteurCsv
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/referentiels')]
        private string $dossier,
    ) {
    }

    /** @return iterable<LigneCsv> */
    public function lire(string $fichier): iterable
    {
        $chemin = "$this->dossier/$fichier";
        $flux = is_file($chemin) ? fopen($chemin, 'r') : false;
        if (false === $flux) {
            throw new ErreurMetier('referentiel.csv.fichier_absent', ['fichier' => $fichier]);
        }

        try {
            $entetes = null;
            for ($numero = 1; false !== $cellules = fgetcsv($flux, escape: ''); ++$numero) {
                if ([null] === $cellules) {
                    continue; // Ligne vide.
                }
                $cellules = array_map(strval(...), $cellules);
                if (null === $entetes) {
                    $entetes = $cellules;
                    continue;
                }
                if (\count($cellules) !== \count($entetes)) {
                    throw new ErreurMetier('referentiel.csv.ligne_invalide', ['fichier' => $fichier, 'ligne' => $numero]);
                }
                yield new LigneCsv($fichier, $numero, array_combine($entetes, $cellules));
            }
        } finally {
            fclose($flux);
        }
    }
}
