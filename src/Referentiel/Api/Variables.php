<?php

declare(strict_types=1);

namespace App\Referentiel\Api;

/** Variables d'adresse des opérations sur les listes. */
final class Variables
{
    /** @param array<string, mixed> $variables */
    public static function liste(array $variables): string
    {
        return \is_string($variables['liste'] ?? null) ? $variables['liste'] : '';
    }

    /** @param array<string, mixed> $variables */
    public static function id(array $variables): int
    {
        return is_numeric($variables['id'] ?? null) ? (int) $variables['id'] : 0;
    }
}
