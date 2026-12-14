<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job;

use DateTimeImmutable;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Throwable;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Event\ExceptionEvent;
use Yokai\Batch\Event\PostExecuteEvent;
use Yokai\Batch\Event\PreExecuteEvent;
use Yokai\Batch\Job\JobExecutor;
use Yokai\Batch\Job\JobInterface;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Registry\JobRegistry;
use Yokai\Batch\Test\Clock\FrozenClock;
use Yokai\Batch\Test\Storage\InMemoryJobExecutionStorage;
use Yokai\Batch\Tests\Dummy\DebugEventDispatcher;
use Yokai\Batch\Warning;

final class JobExecutorTest extends TestCase
{
    private Stub&JobInterface $job;
    private DebugEventDispatcher $dispatcher;
    private FrozenClock $clock;
    private JobExecutor $executor;

    protected function setUp(): void
    {
        $this->job = $this->createMock(JobInterface::class);
        $this->dispatcher = new DebugEventDispatcher();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-12 13:00:00'));
        $this->executor = new JobExecutor(
            JobRegistry::fromJobArray(['test.job_executor' => $this->job]),
            new InMemoryJobExecutionStorage(),
            $this->dispatcher,
            $this->clock,
        );
    }

    public function testLaunch(): void
    {
        $execution = JobExecution::createRoot('123', 'test.job_executor', new InMemoryJobExecutionLogger($this->clock));
        $this->job->expects($this->once())
            ->method('execute')
            ->with($execution)
            ->willReturnCallback(function (JobExecution $execution): void {
                $execution->getSummary()->set('foo', 'FOO');
                $execution->addWarning(new Warning('Test warning on purpose'));
                $this->clock->advance('PT1H2M3S');
            });

        $this->executor->execute($execution);

        self::assertEquals(new DateTimeImmutable('2026-12-12 13:00:00'), $execution->getStartTime());
        self::assertEquals(new DateTimeImmutable('2026-12-12 14:02:03'), $execution->getEndTime());
        self::assertSame(BatchStatus::Completed, $execution->getStatus());
        self::assertSame('FOO', $execution->getSummary()->get('foo'));
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('[2026-12-12 13:00:00] DEBUG: Starting job', $logs);
        self::assertStringContainsString(
            '[2026-12-12 14:02:03] INFO: Job executed successfully {"job":"test.job_executor","duration":"01h 02m 03s"}',
            $logs,
        );
        self::assertStringContainsString('DEBUG: Job produced summary', $logs);
        $events = $this->dispatcher->getEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(PreExecuteEvent::class, $events[0] ?? null);
        self::assertInstanceOf(PostExecuteEvent::class, $events[1] ?? null);
    }

    #[DataProvider('errors')]
    public function testLaunchJobCatchErrors(Throwable $error): void
    {
        $execution = JobExecution::createRoot('123', 'test.job_executor', new InMemoryJobExecutionLogger($this->clock));
        $this->job->expects($this->once())
            ->method('execute')
            ->with($execution)
            ->willReturnCallback(function () use ($error): void {
                $this->clock->advance('PT5S');

                throw $error;
            });

        $this->executor->execute($execution);

        self::assertEquals(new DateTimeImmutable('2026-12-12 13:00:00'), $execution->getStartTime());
        self::assertEquals(new DateTimeImmutable('2026-12-12 13:00:05'), $execution->getEndTime());
        self::assertSame(BatchStatus::Failed, $execution->getStatus());
        self::assertSame($error::class, $execution->getFailures()[0]->getClass());
        self::assertSame($error->getMessage(), $execution->getFailures()[0]->getMessage());
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('DEBUG: Starting job', $logs);
        self::assertStringContainsString(
            'ERROR: Job did not executed successfully {"job":"test.job_executor","duration":"00h 00m 05s"}',
            $logs,
        );
        $events = $this->dispatcher->getEvents();
        self::assertCount(3, $events);
        self::assertInstanceOf(PreExecuteEvent::class, $events[0] ?? null);
        self::assertInstanceOf(ExceptionEvent::class, $events[1] ?? null);
        self::assertInstanceOf(PostExecuteEvent::class, $events[2] ?? null);
    }

    public function testLaunchErrorWithStatusListener(): void
    {
        $execution = JobExecution::createRoot('123', 'test.job_executor', new InMemoryJobExecutionLogger($this->clock));
        $this->job->expects($this->once())
            ->method('execute')
            ->with($execution)
            ->willThrowException($exception = new \RuntimeException());

        $this->dispatcher->addListener(
            ExceptionEvent::class,
            function (ExceptionEvent $event) use ($exception) {
                Assert::assertSame($exception, $event->getException());
                $event->setStatus(BatchStatus::Completed);
            },
        );

        $this->executor->execute($execution);

        self::assertNotNull($execution->getStartTime());
        self::assertNotNull($execution->getEndTime());
        self::assertSame(BatchStatus::Completed, $execution->getStatus());
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('DEBUG: Starting job', $logs);
        self::assertStringContainsString('INFO: Job executed successfully', $logs);
        $events = $this->dispatcher->getEvents();
        self::assertCount(3, $events);
        self::assertInstanceOf(PreExecuteEvent::class, $events[0] ?? null);
        self::assertInstanceOf(ExceptionEvent::class, $events[1] ?? null);
        self::assertInstanceOf(PostExecuteEvent::class, $events[2] ?? null);
    }

    public function testLaunchJobNotExecutable(): void
    {
        $this->job->expects($this->never())
            ->method('execute');

        $execution = JobExecution::createRoot(
            '123',
            'test.job_executor',
            new InMemoryJobExecutionLogger($this->clock),
            BatchStatus::Completed
        );
        $this->executor->execute($execution);

        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('WARNING: Job execution not allowed to be executed', $logs);
        self::assertStringNotContainsString('DEBUG: Starting job', $logs);
        $events = $this->dispatcher->getEvents();
        self::assertCount(0, $events);
    }

    public static function errors(): \Generator
    {
        yield [new \Exception('Triggered for test purpose')];
        yield [new \DivisionByZeroError('Triggered for test purpose')];
    }
}
