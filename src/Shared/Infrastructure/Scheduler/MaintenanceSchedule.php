<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Scheduler;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Periodic jobs, consumed by `worker-outbox` (transport "scheduler_maintenance").
 * Each job is a console command, so the same logic is runnable by hand or from a cron/K8s CronJob.
 *
 * Run exactly one consumer of this schedule. With several replicas, add ->lock() (symfony/lock).
 */
#[AsSchedule('maintenance')]
final readonly class MaintenanceSchedule implements ScheduleProviderInterface
{
    public function __construct(private CacheInterface $cache)
    {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 minute', new RunCommandMessage('app:deliveries:recover')))
            ->add(RecurringMessage::every('1 day', new RunCommandMessage('app:deliveries:partitions'), from: '03:15'))
            // Remember the last run across worker restarts, so a restart neither skips nor repeats jobs.
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true);
    }
}
