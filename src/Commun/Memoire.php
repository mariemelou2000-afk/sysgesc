<?php

declare(strict_types=1);

namespace App\Commun;

/** Quelques opérations dépassent la mémoire accordée par défaut (128 Mo) : grande image, classeur Excel. */
final readonly class Memoire
{
    /** Relève la limite de la requête en cours, sans jamais l'abaisser. */
    public static function garantir(string $besoin): void
    {
        $limite = ini_parse_quantity((string) \ini_get('memory_limit'));
        if ($limite > 0 && $limite < ini_parse_quantity($besoin)) {
            ini_set('memory_limit', $besoin);
        }
    }
}
