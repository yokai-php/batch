<?php

declare(strict_types=1);

namespace Yokai\Batch\Factory\JobExecutionLoggerFactory;

use Psr\Clock\ClockInterface;
use Yokai\Batch\Factory\JobExecutionLoggerFactoryInterface;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\JobExecutionLoggerInterface;

/**
 * Default {@see JobExecutionLoggerFactoryInterface} implementation.
 *
 * Creates an {@see InMemoryJobExecutionLogger}, preserving the behaviour that existed before the logger became pluggable.
 */
final readonly class InMemoryJobExecutionLoggerFactory implements JobExecutionLoggerFactoryInterface
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function create(string $jobExecutionId): JobExecutionLoggerInterface
    {
        return new InMemoryJobExecutionLogger($this->clock);
    }

    public function restore(string $logsReference): JobExecutionLoggerInterface
    {
        return new InMemoryJobExecutionLogger($this->clock, $logsReference);
    }

    public function delete(string $logsReference): void
    {
        // The reference is the logs content itself: it goes away with the job execution, nothing else to delete.
    }
}
