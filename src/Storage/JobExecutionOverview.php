<?php

declare(strict_types=1);

namespace Yokai\Batch\Storage;

use DateTimeInterface;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\JobExecution;

/**
 * A read-only overview of a stored {@see JobExecution}: its identity, its status, and its dates.
 * It has none of the parameters, summary, failures, warnings, child executions or logs.
 *
 * Returned by {@see QueryableJobExecutionStorageInterface::overview()}, to list executions cheaply.
 * It is not a {@see JobExecution}, so it cannot be stored back in place of the complete execution:
 * use {@see JobExecutionStorageInterface::retrieve()} to get the complete execution.
 */
final readonly class JobExecutionOverview
{
    public function __construct(
        private string $id,
        private string $jobName,
        private BatchStatus $status,
        private DateTimeInterface|null $startTime,
        private DateTimeInterface|null $endTime,
        private DateTimeInterface|null $launchedAt,
    ) {
    }

    /**
     * Build the overview of a complete {@see JobExecution}.
     */
    public static function fromJobExecution(JobExecution $execution): self
    {
        return new self(
            $execution->getId(),
            $execution->getJobName(),
            $execution->getStatus(),
            $execution->getStartTime(),
            $execution->getEndTime(),
            $execution->getLaunchedAt(),
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getJobName(): string
    {
        return $this->jobName;
    }

    public function getStatus(): BatchStatus
    {
        return $this->status;
    }

    public function getStartTime(): DateTimeInterface|null
    {
        return $this->startTime;
    }

    public function getEndTime(): DateTimeInterface|null
    {
        return $this->endTime;
    }

    public function getLaunchedAt(): DateTimeInterface|null
    {
        return $this->launchedAt;
    }
}
