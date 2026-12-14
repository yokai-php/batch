<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Factory\JobExecutionLoggerFactory;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Factory\JobExecutionLoggerFactory\InMemoryJobExecutionLoggerFactory;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Test\Clock\FrozenClock;

final class InMemoryJobExecutionLoggerFactoryTest extends TestCase
{
    public function testCreatesJobExecutionLogger(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $logger = $factory->create('job-execution-id');

        self::assertInstanceOf(InMemoryJobExecutionLogger::class, $logger);
    }

    public function testLoggersUseTheClock(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15')));

        $created = $factory->create('job-execution-id');
        $created->info('Created');
        self::assertSame(['[2026-12-12 13:14:15] INFO: Created []'], \iterator_to_array($created->getLogs()));

        $restored = $factory->restore("[2026-12-12 13:00:00] INFO: Restored []\n");
        $restored->info('Then logged');
        self::assertSame(
            ['[2026-12-12 13:00:00] INFO: Restored []', '[2026-12-12 13:14:15] INFO: Then logged []'],
            \iterator_to_array($restored->getLogs()),
        );
    }

    public function testCreatesDistinctInstancesEachCall(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $first = $factory->create('job-execution-id');
        $second = $factory->create('job-execution-id');

        self::assertNotSame($first, $second);
    }

    public function testLogsAreInitiallyEmpty(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $logger = $factory->create('job-execution-id');

        self::assertSame('', $logger->getReference());
        self::assertSame([], \iterator_to_array($logger->getLogs()));
    }

    public function testLogsAreIsolatedBetweenInstances(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $first = $factory->create('job-execution-id');
        $second = $factory->create('job-execution-id');

        $first->info('message for first');

        self::assertStringContainsString('message for first', $first->getReference());
        self::assertSame('', $second->getReference());
    }

    public function testRestoreLoadsExistingContent(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $existing = "line one\nline two";
        $logger = $factory->restore($existing);

        self::assertSame($existing, $logger->getReference());
    }

    public function testRestoreCreatesDistinctInstances(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $first = $factory->restore('some logs');
        $second = $factory->restore('some logs');

        self::assertNotSame($first, $second);
    }

    public function testRestoreFromEmptyReference(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());

        $logger = $factory->restore('');

        self::assertSame('', $logger->getReference());
    }

    public function testDeleteHasNothingToDelete(): void
    {
        $factory = new InMemoryJobExecutionLoggerFactory(new SystemClock());
        $logger = $factory->create('job-execution-id');
        $logger->info('Logs stored with the job execution');

        // the logs are the reference: they go away with the job execution
        $factory->delete($logger->getReference());

        self::assertStringContainsString('Logs stored with the job execution', $logger->getReference());
    }
}
