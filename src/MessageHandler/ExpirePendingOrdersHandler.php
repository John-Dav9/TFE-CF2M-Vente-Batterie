<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ExpirePendingOrders;
use App\Service\PendingOrderExpirer;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ExpirePendingOrdersHandler
{
    public function __construct(
        private readonly PendingOrderExpirer $expirer,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(ExpirePendingOrders $message): void
    {
        $this->expirer->expire(\DateTimeImmutable::createFromInterface($this->clock->now()));
    }
}
