<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Launcher;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Factory\JobExecutionFactory;
use Yokai\Batch\Factory\JobExecutionLoggerFactory\InMemoryJobExecutionLoggerFactory;
use Yokai\Batch\Factory\JobExecutionParametersBuilder\NullJobExecutionParametersBuilder;
use Yokai\Batch\Job\JobExecutionAccessor;
use Yokai\Batch\Job\JobExecutor;
use Yokai\Batch\Job\JobInterface;
use Yokai\Batch\Launcher\SimpleJobLauncher;
use Yokai\Batch\Registry\JobRegistry;
use Yokai\Batch\Test\Factory\SequenceJobExecutionIdGenerator;
use Yokai\Batch\Test\Storage\InMemoryJobExecutionStorage;

final class SimpleJobLauncherTest extends TestCase
{
    public function test(): void
    {
        $job = $this->createStub(JobInterface::class);

        $launcher = new SimpleJobLauncher(
            new JobExecutionAccessor(
                new JobExecutionFactory(
                    new SequenceJobExecutionIdGenerator(['123']),
                    new NullJobExecutionParametersBuilder(),
                    new InMemoryJobExecutionLoggerFactory(new SystemClock()),
                    new SystemClock(),
                ),
                $jobExecutionStorage = new InMemoryJobExecutionStorage(),
            ),
            new JobExecutor(
                JobRegistry::fromJobArray(['phpunit' => $job]),
                $jobExecutionStorage,
                null,
                new SystemClock(),
            ),
        );

        $execution = $launcher->launch('phpunit');
        self::assertSame('phpunit', $execution->getJobName());
        self::assertSame('123', $execution->getId());
        self::assertSame(BatchStatus::Completed, $execution->getStatus());
        self::assertSame($execution, $jobExecutionStorage->retrieve('phpunit', '123'));
    }
}
