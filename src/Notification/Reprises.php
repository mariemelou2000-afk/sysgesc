<?php

declare(strict_types=1);

namespace App\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/** Reprises d'un courriel qui n'est pas parti (RG-132) : une par délai, puis abandon. */
final readonly class Reprises implements RetryStrategyInterface
{
    /** @param non-empty-list<int> $delais en minutes */
    public function __construct(
        #[Autowire(param: 'app.notifications.reprises')]
        private array $delais,
    ) {
    }

    public function isRetryable(Envelope $message, ?\Throwable $throwable = null): bool
    {
        return RedeliveryStamp::getRetryCountFromEnvelope($message) < \count($this->delais);
    }

    /** @return int en millisecondes */
    public function getWaitingTime(Envelope $message, ?\Throwable $throwable = null): int
    {
        return 60_000 * $this->delais[min(RedeliveryStamp::getRetryCountFromEnvelope($message), \count($this->delais) - 1)];
    }
}
