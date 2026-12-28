<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

final readonly class AviserDemandeur
{
    public function __construct(public int $demande)
    {
    }
}
