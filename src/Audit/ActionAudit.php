<?php

declare(strict_types=1);

namespace App\Audit;

enum ActionAudit: string
{
    case Creation = 'CREATION';
    case Modification = 'MODIFICATION';
    case Suppression = 'SUPPRESSION';
}
