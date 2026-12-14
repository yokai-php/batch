<?php

declare(strict_types=1);

namespace Yokai\Batch\Factory;

use Yokai\Batch\Exception\CannotDeleteLogsException;
use Yokai\Batch\Logger\JobExecutionLoggerInterface;

/**
 * Manages {@see JobExecutionLoggerInterface} instances for the full lifecycle of a job execution:
 * creation of new executions, restoration of existing ones from storage, and deletion of their logs.
 *
 * Inject a custom implementation to control how logs are collected and where they are stored
 * (in-memory, file, database…).
 */
interface JobExecutionLoggerFactoryInterface
{
    /**
     * Creates a fresh logger for a new job execution.
     */
    public function create(string $jobExecutionId): JobExecutionLoggerInterface;

    /**
     * Restores a logger from a previously stored reference.
     * Used when deserializing a {@see \Yokai\Batch\JobExecution} from storage.
     *
     * @param string $logsReference The value previously returned by {@see JobExecutionLoggerInterface::getReference()}
     */
    public function restore(string $logsReference): JobExecutionLoggerInterface;

    /**
     * Deletes the logs designated by a reference.
     * Used by storages when a {@see \Yokai\Batch\JobExecution} is removed or purged, before the job execution itself,
     * so a failure leaves the job execution in place, and the removal can be tried again.
     *
     * Logs that do not exist (anymore) are not an error.
     * A reference which designates no logs this factory manages (logs written by another factory, for instance)
     * is ignored.
     *
     * @param string $logsReference The value previously returned by {@see JobExecutionLoggerInterface::getReference()}
     *
     * @throws CannotDeleteLogsException When logs exist, but cannot be deleted
     */
    public function delete(string $logsReference): void;
}
