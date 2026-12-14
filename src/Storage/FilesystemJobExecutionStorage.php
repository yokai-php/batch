<?php

declare(strict_types=1);

namespace Yokai\Batch\Storage;

use Generator;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;
use Yokai\Batch\Exception\CannotRemoveJobExecutionException;
use Yokai\Batch\Exception\CannotStoreJobExecutionException;
use Yokai\Batch\Exception\FilesystemException;
use Yokai\Batch\Exception\JobExecutionNotFoundException;
use Yokai\Batch\Factory\JobExecutionLoggerFactoryInterface;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Serializer\JobExecutionSerializerInterface;

/**
 * This {@see JobExecutionStorageInterface} do persist {@see JobExecution} on a filesystem.
 * Every {@see JobExecution} will be stored on an individual file,
 * in a dir named with the job name : /path/to/dir/{job name}/{execution id}.{extension}.
 *
 * Example:
 *
 *     /path/to/dir/
 *     ├── import/
 *     │   └── 61519f8e0e868.json
 *     │   └── 61519f8e465a6.json
 *     ├── export/
 *     │   └── 61519f8e0f4a7.json
 *     │   └── 61519f8e46fb3.json
 *
 * Removing a {@see JobExecution} also deletes its logs, with the {@see JobExecutionLoggerFactoryInterface}.
 */
final readonly class FilesystemJobExecutionStorage implements QueryableJobExecutionStorageInterface
{
    public function __construct(
        private JobExecutionSerializerInterface $serializer,
        private JobExecutionLoggerFactoryInterface $loggerFactory,
        private string $directory,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function store(JobExecution $execution): void
    {
        try {
            $this->executionToFile($execution);
        } catch (Throwable $exception) {
            throw new CannotStoreJobExecutionException($execution->getJobName(), $execution->getId(), $exception);
        }
    }

    public function remove(JobExecution $execution): void
    {
        try {
            $path = $this->buildFilePath($execution->getJobName(), $execution->getId());
            if (!\file_exists($path)) {
                throw FilesystemException::fileNotFound($path);
            }
            // Logs first: if they cannot be deleted, the job execution stays, and its removal can be tried again.
            // Child job executions share the logs of their root job execution.
            if ($execution->getParentExecution() === null) {
                $this->loggerFactory->delete($execution->getLogger()->getReference());
            }
            if (!@\unlink($path)) {
                throw FilesystemException::cannotRemoveFile($path);
            }
        } catch (Throwable $exception) {
            throw new CannotRemoveJobExecutionException($execution->getJobName(), $execution->getId(), $exception);
        }
    }

    public function retrieve(string $jobName, string $executionId): JobExecution
    {
        try {
            $path = $this->buildFilePath($jobName, $executionId);

            return $this->fileToExecution($path);
        } catch (Throwable $exception) {
            throw new JobExecutionNotFoundException($jobName, $executionId, $exception);
        }
    }

    public function list(string $jobName): iterable
    {
        $glob = new \GlobIterator($this->buildFilePath($jobName, '*'));
        /** @var \SplFileInfo $file */
        foreach ($glob as $file) {
            $execution = $this->readFile($file->getPathname());
            if ($execution !== null) {
                yield $execution;
            }
        }
    }

    public function query(Query $query): iterable
    {
        // the matching executions were read once to be filtered and sorted, only the ones of the page are read again
        // an execution changed in between is filtered again, but keeps its place in the order
        foreach (\array_keys($this->find($query)) as $path) {
            $execution = $this->readFile($path);
            if ($execution !== null && $this->matches(JobExecutionOverview::fromJobExecution($execution), $query)) {
                yield $execution;
            }
        }
    }

    public function overview(Query $query): iterable
    {
        return \array_values($this->find($query));
    }

    public function count(Query $query): int
    {
        return \iterator_count($this->scan($query));
    }

    public function purge(Query $query): void
    {
        // the files are listed before any is removed, not to alter the list while reading it
        // each job execution is read again, one at a time, to delete its logs: the overview does not hold them
        // an execution changed in between is filtered again, and left as it is if it does not match anymore
        foreach (\array_keys(\iterator_to_array($this->scan($query))) as $path) {
            $execution = $this->readFile($path);
            if ($execution !== null && $this->matches(JobExecutionOverview::fromJobExecution($execution), $query)) {
                $this->remove($execution);
            }
        }
    }

    /**
     * Overview of the job executions matching the query, sorted, limited, and indexed by file path.
     *
     * @return array<string, JobExecutionOverview>
     */
    private function find(Query $query): array
    {
        $overviews = \iterator_to_array($this->scan($query));

        $order = match ($query->sort()) {
            SortDirection::StartAsc  => static fn(JobExecutionOverview $left, JobExecutionOverview $right): int => $left->getStartTime() <=> $right->getStartTime(),
            SortDirection::StartDesc => static fn(JobExecutionOverview $left, JobExecutionOverview $right): int => $right->getStartTime() <=> $left->getStartTime(),
            SortDirection::EndAsc    => static fn(JobExecutionOverview $left, JobExecutionOverview $right): int => $left->getEndTime() <=> $right->getEndTime(),
            SortDirection::EndDesc   => static fn(JobExecutionOverview $left, JobExecutionOverview $right): int => $right->getEndTime() <=> $left->getEndTime(),
            default => null,
        };

        if ($order) {
            \uasort($overviews, $order);
        }

        return \array_slice($overviews, $query->offset(), $query->limit(), true);
    }

    /**
     * Read every stored job execution, one at a time, and yield the overview of those matching the query filters.
     * Each complete job execution is released as soon as it has been filtered.
     *
     * @return Generator<string, JobExecutionOverview> overviews indexed by file path
     */
    private function scan(Query $query): Generator
    {
        $glob = new \GlobIterator(
            \implode(DIRECTORY_SEPARATOR, [$this->directory, '**', '*']) . '.' . $this->serializer->extension(),
        );
        /** @var \SplFileInfo $file */
        foreach ($glob as $file) {
            $execution = $this->readFile($file->getPathname());
            if ($execution === null) {
                continue;
            }

            $overview = JobExecutionOverview::fromJobExecution($execution);
            unset($execution);
            if ($this->matches($overview, $query)) {
                yield $file->getPathname() => $overview;
            }
        }
    }

    private function matches(JobExecutionOverview $execution, Query $query): bool
    {
        $names = $query->jobs();
        if ($names !== [] && !\in_array($execution->getJobName(), $names, true)) {
            return false;
        }

        $ids = $query->ids();
        if ($ids !== [] && !\in_array($execution->getId(), $ids, true)) {
            return false;
        }

        $statuses = $query->statuses();
        if ($statuses !== [] && !\in_array($execution->getStatus(), $statuses, true)) {
            return false;
        }

        $startTime = $execution->getStartTime();
        $startDateFrom = $query->startTime()?->getFrom();
        if ($startDateFrom !== null && ($startTime === null || $startTime < $startDateFrom)) {
            return false;
        }
        $startDateTo = $query->startTime()?->getTo();
        if ($startDateTo !== null && ($startTime === null || $startTime > $startDateTo)) {
            return false;
        }

        $endTime = $execution->getEndTime();
        $endDateFrom = $query->endTime()?->getFrom();
        if ($endDateFrom !== null && ($endTime === null || $endTime < $endDateFrom)) {
            return false;
        }
        $endDateTo = $query->endTime()?->getTo();
        if ($endDateTo !== null && ($endTime === null || $endTime > $endDateTo)) {
            return false;
        }

        return true;
    }

    /**
     * Read a stored job execution, or log a warning and return null if the file cannot be read.
     */
    private function readFile(string $path): JobExecution|null
    {
        try {
            return $this->fileToExecution($path);
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Failed to read job execution file, skipping.',
                ['file' => $path, 'exception' => $exception],
            );

            return null;
        }
    }

    private function buildFilePath(string $jobName, string $executionId): string
    {
        return \implode(DIRECTORY_SEPARATOR, [$this->directory, $jobName, $executionId])
            . '.' . $this->serializer->extension();
    }

    private function executionToFile(JobExecution $execution): void
    {
        $path = $this->buildFilePath($execution->getJobName(), $execution->getId());
        $dir = \dirname($path);
        if (!\is_dir($dir) && @\mkdir($dir, 0777, true) === false) {
            throw FilesystemException::cannotCreateDir($path);
        }

        $content = $this->serializer->serialize($execution);

        if (@\file_put_contents($path, $content) === false) {
            throw FilesystemException::cannotWriteFile($path);
        }
    }

    private function fileToExecution(string $file): JobExecution
    {
        $content = @\file_get_contents($file);
        if ($content === false) {
            throw FilesystemException::cannotReadFile($file);
        }

        return $this->serializer->unserialize($content);
    }
}
