<?php

declare(strict_types=1);

namespace App\Referentiel\Chargement;

/** Nombre d'éléments ajoutés et déjà présents, par fichier. */
final class BilanChargement
{
    /** @var array<string, array{ajoutes: int, presents: int}> */
    private array $fichiers = [];

    public function ajoute(string $fichier): void
    {
        $this->fichiers[$fichier] ??= ['ajoutes' => 0, 'presents' => 0];
        ++$this->fichiers[$fichier]['ajoutes'];
    }

    public function present(string $fichier): void
    {
        $this->fichiers[$fichier] ??= ['ajoutes' => 0, 'presents' => 0];
        ++$this->fichiers[$fichier]['presents'];
    }

    /** @return array<string, array{ajoutes: int, presents: int}> */
    public function parFichier(): array
    {
        return $this->fichiers;
    }

    public function totalAjoutes(): int
    {
        return array_sum(array_column($this->fichiers, 'ajoutes'));
    }
}
