<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Exception\ImmutablePropertyException;
use Yokai\Batch\Exception\UndefinedJobParameterException;
use Yokai\Batch\Failure;
use Yokai\Batch\JobExecution;
use Yokai\Batch\JobParameters;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Summary;
use Yokai\Batch\Warning;

final class JobExecutionTest extends TestCase
{
    public function testConstruct(): void
    {
        $fullJobExecution = JobExecution::createChild(
            $parent = JobExecution::createRoot(
                '123456789',
                'parent',
                new InMemoryJobExecutionLogger(new SystemClock())
            ),
            'export',
            $status = BatchStatus::Stopped,
            $parameters = new JobParameters(),
            $summary = new Summary(),
        );
        $fullJobExecution->setStartTime($startTime = new \DateTimeImmutable());
        $fullJobExecution->setEndTime($endTime = new \DateTime());
        $minimalJobExecution = JobExecution::createRoot(
            '987654321',
            'import',
            new InMemoryJobExecutionLogger(new SystemClock())
        );

        self::assertSame($parent, $parent->getRootExecution());

        self::assertSame($parent, $fullJobExecution->getParentExecution());
        self::assertSame($parent, $fullJobExecution->getRootExecution());
        self::assertSame('123456789', $fullJobExecution->getId());
        self::assertSame('export', $fullJobExecution->getJobName());
        self::assertSame($status, $fullJobExecution->getStatus());
        self::assertSame($parameters, $fullJobExecution->getParameters());
        self::assertSame($summary, $fullJobExecution->getSummary());
        self::assertSame($startTime, $fullJobExecution->getStartTime());
        self::assertSame($endTime, $fullJobExecution->getEndTime());

        self::assertSame($minimalJobExecution, $minimalJobExecution->getRootExecution());
        self::assertSame('987654321', $minimalJobExecution->getId());
        self::assertSame('import', $minimalJobExecution->getJobName());
        self::assertSame(BatchStatus::Pending, $minimalJobExecution->getStatus());
        self::assertNotSame($parameters, $minimalJobExecution->getParameters());
        self::assertInstanceOf(JobParameters::class, $minimalJobExecution->getParameters());
        self::assertNotSame($summary, $minimalJobExecution->getSummary());
        self::assertInstanceOf(Summary::class, $minimalJobExecution->getSummary());
        self::assertNotSame($startTime, $minimalJobExecution->getStartTime());
        self::assertNull($minimalJobExecution->getStartTime());
        self::assertNotSame($endTime, $minimalJobExecution->getEndTime());
        self::assertNull($minimalJobExecution->getEndTime());
    }

    public function testGetParameter(): void
    {
        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock()),
            null,
            new JobParameters(
                ['null' => null, 'string' => 'foo', 'array' => [], 'bool' => false, 'int' => 0, 'float' => 0.000],
            ),
        );

        self::assertNull($jobExecution->getParameter('null'));
        self::assertSame('foo', $jobExecution->getParameter('string'));
        self::assertSame([], $jobExecution->getParameter('array'));
        self::assertFalse($jobExecution->getParameter('bool'));
        self::assertSame(0, $jobExecution->getParameter('int'));
        self::assertSame(0.000, $jobExecution->getParameter('float'));
    }

    public function testGetUndefinedParameter(): void
    {
        $this->expectException(UndefinedJobParameterException::class);

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock()),
            null,
            new JobParameters(
                ['null' => null, 'string' => 'foo', 'array' => [], 'bool' => false, 'int' => 0, 'float' => 0.000],
            ),
        );

        $jobExecution->getParameter('notset');
    }

    public function testInitStartTime(): void
    {
        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertNull($jobExecution->getStartTime());
        $jobExecution->setStartTime($time = new \DateTime());
        self::assertSame($time, $jobExecution->getStartTime());
    }

    public function testStartTimeIsImmutable(): void
    {
        $this->expectException(ImmutablePropertyException::class);

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        $jobExecution->setStartTime(new \DateTime());
        $jobExecution->setStartTime(new \DateTime());
    }

    public function testInitEndTime(): void
    {
        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertNull($jobExecution->getEndTime());
        $jobExecution->setEndTime($time = new \DateTime());
        self::assertSame($time, $jobExecution->getEndTime());
    }

    public function testEndTimeIsImmutable(): void
    {
        $this->expectException(ImmutablePropertyException::class);

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        $jobExecution->setEndTime(new \DateTime());
        $jobExecution->setEndTime(new \DateTime());
    }

    public function testInitLaunchedAt(): void
    {
        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertNull($jobExecution->getLaunchedAt());
        $jobExecution->setLaunchedAt($time = new \DateTimeImmutable());
        self::assertSame($time, $jobExecution->getLaunchedAt());
    }

    public function testLaunchedAtIsImmutable(): void
    {
        $this->expectException(ImmutablePropertyException::class);

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        $jobExecution->setLaunchedAt(new \DateTimeImmutable());
        $jobExecution->setLaunchedAt(new \DateTimeImmutable());
    }

    public function testChangeStatus(): void
    {
        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertSame(BatchStatus::Pending, $jobExecution->getStatus());
        $jobExecution->setStatus(BatchStatus::Completed);
        self::assertSame(BatchStatus::Completed, $jobExecution->getStatus());
    }

    public function testManipulatesFailures(): void
    {
        $failureMessage = fn(Failure $failure): string => $failure->getMessage();
        $failureToString = fn(Failure $failure): string => (string)$failure;

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertSame([], \array_map($failureMessage, $jobExecution->getFailures()));
        self::assertSame([], \array_map($failureMessage, $jobExecution->getAllFailures()));
        $jobExecution->addFailureException(new \Exception('Job Failure'));
        self::assertSame(['Job Failure'], \array_map($failureMessage, $jobExecution->getFailures()));
        self::assertSame(['Job Failure'], \array_map($failureMessage, $jobExecution->getAllFailures()));

        $jobExecution->addChildExecution($prepareJobExecution = $jobExecution->createChildExecution('prepare'));
        $jobExecution->addChildExecution($exportJobExecution = $jobExecution->createChildExecution('export'));
        $prepareJobExecution->addFailureException(new \Exception('Prepare Job Failure'));
        $exportJobExecution->addFailureException(new \Exception('Export Job Failure'));

        self::assertSame(['Job Failure'], \array_map($failureMessage, $jobExecution->getFailures()));
        self::assertSame(
            ['Job Failure', 'Prepare Job Failure', 'Export Job Failure'],
            \array_map($failureMessage, $jobExecution->getAllFailures()),
        );
        self::assertSame(
            ['Job Failure', 'Prepare Job Failure', 'Export Job Failure'],
            \array_map($failureToString, $jobExecution->getAllFailures()),
        );

        $logs = $jobExecution->getLogger()->getLogsContent();
        self::assertStringContainsString('ERROR: Job Failure', $logs);
        self::assertStringContainsString('ERROR: Prepare Job Failure', $logs);
        self::assertStringContainsString('ERROR: Export Job Failure', $logs);
    }

    public function testManipulatesWarnings(): void
    {
        $warningMessage = fn(Warning $warning): string => $warning->getMessage();
        $warningToString = fn(Warning $warning): string => (string)$warning;

        $jobExecution = JobExecution::createRoot(
            '123456789',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock())
        );
        self::assertSame([], \array_map($warningMessage, $jobExecution->getWarnings()));
        self::assertSame([], \array_map($warningMessage, $jobExecution->getAllWarnings()));
        $jobExecution->addWarning(new Warning('Job Warning', [], ['foo' => 'FOO']));
        self::assertSame(['Job Warning'], \array_map($warningMessage, $jobExecution->getWarnings()));
        self::assertSame(['Job Warning'], \array_map($warningMessage, $jobExecution->getAllWarnings()));

        $jobExecution->addChildExecution($prepareChildExecution = $jobExecution->createChildExecution('prepare'));
        $jobExecution->addChildExecution($exportChildExecution = $jobExecution->createChildExecution('export'));
        $prepareChildExecution->addWarning(new Warning('Prepare Job Warning'));
        $exportChildExecution->addWarning(new Warning('Export Job Warning', [], ['bar' => 'BAR']));

        self::assertSame(['Job Warning'], \array_map($warningMessage, $jobExecution->getWarnings()));
        self::assertSame(
            ['Job Warning', 'Prepare Job Warning', 'Export Job Warning'],
            \array_map($warningMessage, $jobExecution->getAllWarnings()),
        );
        self::assertSame(
            ['Job Warning', 'Prepare Job Warning', 'Export Job Warning'],
            \array_map($warningToString, $jobExecution->getAllWarnings()),
        );

        $logs = $jobExecution->getLogger()->getLogsContent();
        self::assertStringContainsString('WARNING: Job Warning {"foo":"FOO"}', $logs);
        self::assertStringContainsString('WARNING: Prepare Job Warning', $logs);
        self::assertStringContainsString('WARNING: Export Job Warning {"bar":"BAR"}', $logs);
    }

    public function testComputesDuration(): void
    {
        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        self::assertNull($jobExecution->getDuration(), 'Not started');

        $jobExecution->setStartTime(\DateTimeImmutable::createFromFormat('Y-m-d H:i:s', '2019-01-01 10:00:00'));
        self::assertNull($jobExecution->getDuration(), 'Not ended');

        $jobExecution->setEndTime(\DateTimeImmutable::createFromFormat('Y-m-d H:i:s', '2019-01-01 17:30:15'));
        self::assertSame(
            '07h 30m 15s',
            $jobExecution->getDuration()?->format('%Hh %Im %Ss'),
        );
    }

    public function testDurationNeedsAStartTime(): void
    {
        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        $jobExecution->setEndTime(\DateTimeImmutable::createFromFormat('Y-m-d H:i:s', '2019-01-01 17:30:15'));

        self::assertNull($jobExecution->getDuration());
    }
}
