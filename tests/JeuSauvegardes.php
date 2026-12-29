<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commun\Calendrier;
use App\Sauvegarde\CopieBase;
use App\Sauvegarde\SauvegardeInvalide;
use App\Sauvegarde\Sauvegardes;
use Symfony\Component\Filesystem\Filesystem;

/** Sauvegardes dans un dossier à part : deux dernières et deux mensuelles gardées. */
trait JeuSauvegardes
{
    private string $dossier;
    private string $stockage;

    private function ouvrirDossier(): void
    {
        $this->dossier = sys_get_temp_dir().'/sauvegarde-essai-'.getmypid();
        $this->stockage = "$this->dossier/stockage";
        $this->fermerDossier();
    }

    private function fermerDossier(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    /** Où est gardé un fichier de ce contenu. */
    private function copie(string $contenu): string
    {
        $empreinte = hash('sha256', $contenu);

        return "$this->dossier/copies/fichiers/".substr($empreinte, 0, 2)."/$empreinte";
    }

    private function refuser(string $cle, callable $action): void
    {
        try {
            $action();
            self::fail("Accepté : $cle");
        } catch (SauvegardeInvalide $refus) {
            self::assertSame($cle, $refus->cle);
        }
    }

    private function sauvegardes(?CopieBase $base = null): Sauvegardes
    {
        return new Sauvegardes($base ?? new CopieBase($this->em()->getConnection()), self::getContainer()->get(Calendrier::class), $this->stockage, "$this->dossier/copies", 2, 2);
    }
}
