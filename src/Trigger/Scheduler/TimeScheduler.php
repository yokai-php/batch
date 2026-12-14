<?php

declare(strict_types=1);

namespace Yokai\Batch\Trigger\Scheduler;

use DateTimeInterface;
use Psr\Clock\ClockInterface;
use Yokai\Batch\JobExecution;

/**
 * This scheduler implementation uses constructor settings to compute schedules.
 * The main setting is a {@see DateTimeInterface} that will be converted to a closure,
 * if that date is before job execution start time, the associated job schedule will be triggered.
 * When the job execution has not started, the date is compared to the current time of the clock.
 *
 * Example :
 *
 *     new TimeScheduler([
 *         [new DateTimeImmutable('yesterday'), 'job.name'],
 *         [new DateTimeImmutable('yesterday'), 'job.name', ['with' => 'parameters']],
 *         [new DateTimeImmutable('yesterday'), 'job.name', [], 'job_id'],
 *     ], $clock);
 */
final class TimeScheduler extends CallbackScheduler
{
    /**
     * @param list<array{0: DateTimeInterface, 1: string, 2?: array<string, mixed>|null, 3?: string|null}> $config
     */
    public function __construct(array $config, ClockInterface $clock)
    {
        $parentConfig = [];
        foreach ($config as $entry) {
            $parentConfig[] = [
                fn(JobExecution $execution) => $entry[0] <= ($execution->getStartTime() ?? $clock->now()),
                $entry[1],
                $entry[2] ?? [],
                $entry[3] ?? null,
            ];
        }
        parent::__construct($parentConfig);
    }
}
