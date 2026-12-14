<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Storage;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Storage\JobExecutionOverview;

final class JobExecutionOverviewTest extends TestCase
{
    public function testConstruct(): void
    {
        $overview = new JobExecutionOverview(
            '123',
            'export',
            BatchStatus::Running,
            $start = new DateTimeImmutable('2021-09-20 10:35:48'),
            null,
            $launched = new DateTimeImmutable('2021-09-20 10:35:40'),
        );

        self::assertSame('123', $overview->getId());
        self::assertSame('export', $overview->getJobName());
        self::assertSame(BatchStatus::Running, $overview->getStatus());
        self::assertSame($start, $overview->getStartTime());
        self::assertNull($overview->getEndTime());
        self::assertSame($launched, $overview->getLaunchedAt());
    }

    public function testFromJobExecution(): void
    {
        $execution = JobExecution::createRoot('123', 'export', new NullJobExecutionLogger(), BatchStatus::Completed);
        $execution->setLaunchedAt($launched = new DateTimeImmutable('2021-09-20 10:35:40'));
        $execution->setStartTime($start = new DateTimeImmutable('2021-09-20 10:35:48'));
        $execution->setEndTime($end = new DateTimeImmutable('2021-09-20 10:36:00'));

        $overview = JobExecutionOverview::fromJobExecution($execution);

        self::assertSame('123', $overview->getId());
        self::assertSame('export', $overview->getJobName());
        self::assertSame(BatchStatus::Completed, $overview->getStatus());
        self::assertSame($start, $overview->getStartTime());
        self::assertSame($end, $overview->getEndTime());
        self::assertSame($launched, $overview->getLaunchedAt());
    }
}
