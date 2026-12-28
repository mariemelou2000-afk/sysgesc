<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

final readonly class SignalerChef
{
    public function __construct(public int $etablissement, public int $auteur)
    {
    }
}
