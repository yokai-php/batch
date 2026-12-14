<?php

declare(strict_types=1);

namespace Yokai\Batch\Storage;

use Yokai\Batch\JobExecution;

/**
 * Fetch a list of all {@see JobExecution}, matching a query.
 */
interface QueryableJobExecutionStorageInterface extends ListableJobExecutionStorageInterface
{
    /**
     * Execute query against stored job executions, and return the matching list.
     *
     * @return iterable<JobExecution>
     */
    public function query(Query $query): iterable;

    /**
     * Execute query against stored job executions, and return an overview of the matching list.
     * Filters, sort, limit and offset are the same as with {@see QueryableJobExecutionStorageInterface::query()},
     * but parameters, summary, failures, warnings, child executions and logs are not loaded.
     * Use it to list executions; use {@see JobExecutionStorageInterface::retrieve()} to get a complete one.
     *
     * @return iterable<JobExecutionOverview>
     */
    public function overview(Query $query): iterable;

    /**
     * Execute query against stored job executions, and return count result.
     * Note: limit and offset from the query are ignored — all matching executions are counted.
     */
    public function count(Query $query): int;

    /**
     * Delete all job executions matching the given query.
     * Note: limit and offset from the query are ignored — all matching executions are deleted.
     */
    public function purge(Query $query): void;
}
