<?php

declare(strict_types=1);

namespace App\Fichier;

/** Fichier contrôlé et rangé dans le stockage. */
final readonly class FichierDepose
{
    public function __construct(
        /** Relatif au dossier de stockage ; choisi par l'application, jamais par l'utilisateur. */
        public string $chemin,
        public string $nom,
        public int $taille,
        public string $mime,
        public string $empreinte,
    ) {
    }
}
