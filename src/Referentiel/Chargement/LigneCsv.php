<?php

declare(strict_types=1);

namespace App\Referentiel\Chargement;

use App\Commun\Erreur\ErreurMetier;

/** Ligne d'un fichier de référence ; chaque anomalie est signalée avec son fichier et sa ligne. */
final readonly class LigneCsv
{
    /** @param array<string, string> $valeurs */
    public function __construct(
        private string $fichier,
        public int $numero,
        private array $valeurs,
    ) {
    }

    /** Valeur obligatoire. */
    public function texte(string $colonne): string
    {
        return $this->facultatif($colonne) ?? throw $this->erreur('valeur_absente', $colonne);
    }

    /** Valeur vide : null. */
    public function facultatif(string $colonne): ?string
    {
        $valeur = trim($this->valeurs[$colonne] ?? throw $this->erreur('colonne_absente', $colonne));

        return '' === $valeur ? null : $valeur;
    }

    /** Colonne que certains fichiers n'ont pas. */
    public function siPresente(string $colonne): ?string
    {
        return isset($this->valeurs[$colonne]) ? $this->facultatif($colonne) : null;
    }

    public function estOui(string $colonne): bool
    {
        return match (mb_strtolower($this->texte($colonne))) {
            'oui' => true,
            'non' => false,
            default => throw $this->erreur('valeur_inconnue', $colonne),
        };
    }

    public function entier(string $colonne): int
    {
        $valeur = filter_var($this->texte($colonne), \FILTER_VALIDATE_INT);

        return false === $valeur ? throw $this->erreur('valeur_inconnue', $colonne) : $valeur;
    }

    /** @param 'colonne_absente'|'valeur_absente'|'valeur_inconnue' $motif */
    public function erreur(string $motif, string $colonne): ErreurMetier
    {
        return new ErreurMetier("referentiel.csv.$motif", [
            'fichier' => $this->fichier,
            'ligne' => $this->numero,
            'colonne' => $colonne,
        ]);
    }
}
