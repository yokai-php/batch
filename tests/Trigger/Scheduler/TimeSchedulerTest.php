<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Trigger\Scheduler;

use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Clock\FrozenClock;
use Yokai\Batch\Trigger\Scheduler\ScheduledJob;
use Yokai\Batch\Trigger\Scheduler\TimeScheduler;

final class TimeSchedulerTest extends TestCase
{
    public function test(): void
    {
        $scheduler = new TimeScheduler(
            [
                [new DateTimeImmutable('2026-01-01 00:00:00'), 'past', ['config' => 'value'], 'past_job_id'],
                [new DateTimeImmutable('2026-01-03 00:00:00'), 'future'],
                [new DateTime('2026-01-01 23:59:59'), 'just_before'],
            ],
            new FrozenClock(new DateTimeImmutable('2000-01-01 00:00:00')),
        );

        $execution = JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger());
        $execution->setStartTime(new DateTimeImmutable('2026-01-02 00:00:00'));

        /** @var ScheduledJob[] $scheduled */
        $scheduled = \iterator_to_array($scheduler->get($execution));
        self::assertCount(2, $scheduled);
        self::assertSame('past', $scheduled[0]->getJobName());
        self::assertSame(['config' => 'value'], $scheduled[0]->getParameters());
        self::assertSame('past_job_id', $scheduled[0]->getId());
        self::assertSame('just_before', $scheduled[1]->getJobName());
        self::assertSame([], $scheduled[1]->getParameters());
        self::assertNull($scheduled[1]->getId());
    }

    public function testComparesToTheClockWhenTheExecutionHasNotStarted(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-01-02 00:00:00'));
        $scheduler = new TimeScheduler(
            [
                [new DateTimeImmutable('2026-01-01 00:00:00'), 'past'],
                [new DateTimeImmutable('2026-01-03 00:00:00'), 'future'],
            ],
            $clock,
        );

        $execution = JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger());

        /** @var ScheduledJob[] $scheduled */
        $scheduled = \iterator_to_array($scheduler->get($execution));
        self::assertCount(1, $scheduled);
        self::assertSame('past', $scheduled[0]->getJobName());

        $clock->advance('P2D');

        /** @var ScheduledJob[] $scheduled */
        $scheduled = \iterator_to_array($scheduler->get($execution));
        self::assertCount(2, $scheduled);
        self::assertSame('past', $scheduled[0]->getJobName());
        self::assertSame('future', $scheduled[1]->getJobName());
    }
}
