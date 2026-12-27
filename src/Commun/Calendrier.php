<?php

declare(strict_types=1);

namespace App\Commun;

use Psr\Clock\ClockInterface;

/** Dates sans heure, au jour du Cameroun (docs/10 §6) : à 23 h 30 UTC, le jour a déjà changé à Douala. */
final readonly class Calendrier
{
    public const string FUSEAU = 'Africa/Douala';

    public function __construct(private ClockInterface $horloge)
    {
    }

    public function aujourdhui(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->horloge->now()->setTimezone(new \DateTimeZone(self::FUSEAU))->format('Y-m-d'), new \DateTimeZone('UTC'));
    }

    public function maintenant(): \DateTimeImmutable
    {
        return $this->horloge->now()->setTimezone(new \DateTimeZone('UTC'));
    }
}
