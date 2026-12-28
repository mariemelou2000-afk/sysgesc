<?php

declare(strict_types=1);

namespace App\Commun\Langue;

/** Langues de la plateforme, à parité (RG-93). */
enum Langue: string
{
    case Francais = 'fr';
    case Anglais = 'en';

    public const self PAR_DEFAUT = self::Francais;

    /** @return non-empty-list<string> */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Celui qu'Excel attend : la virgule est déjà prise par les décimales françaises. */
    public function separateurCsv(): string
    {
        return self::Anglais === $this ? ',' : ';';
    }
}
