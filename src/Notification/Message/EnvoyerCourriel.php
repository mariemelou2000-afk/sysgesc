<?php

declare(strict_types=1);

namespace App\Notification\Message;

/** Traité par « messenger:consume courriels » (tâche planifiée). */
final readonly class EnvoyerCourriel
{
    public function __construct(public int $notificationId)
    {
    }
}
