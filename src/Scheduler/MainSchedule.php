<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Message\ExpirePendingOrders;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Tâches périodiques, consommées par `messenger:consume scheduler_default` (worker, ADR 0005).
 */
#[AsSchedule('default')]
final class MainSchedule implements ScheduleProviderInterface
{
    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            // Une exécution manquée (worker arrêté) est rattrapée une seule fois.
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->add(RecurringMessage::every('15 minutes', new ExpirePendingOrders()));
    }
}
