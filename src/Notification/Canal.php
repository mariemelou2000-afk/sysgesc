<?php

declare(strict_types=1);

namespace App\Notification;

/** Clés techniques des canaux (docs/04 §5). */
enum Canal: string
{
    case Application = 'APPLICATION';
    case Courriel = 'COURRIEL';
}
