<?php

declare(strict_types=1);

namespace App\Commun\Export;

final readonly class Feuille
{
    /**
     * @param string                                                   $nom     31 caractères au plus
     * @param list<string>                                             $entetes
     * @param iterable<list<string|int|float|\DateTimeInterface|null>> $lignes  lues une à une
     */
    public function __construct(public string $nom, public array $entetes, public iterable $lignes)
    {
    }
}
