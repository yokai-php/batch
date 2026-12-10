<?php

declare(strict_types=1);

namespace Yokai\Batch\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\NullLogger;
use Stringable;
use Yokai\Batch\Event\PostExecuteEvent;
use Yokai\Batch\Event\PreExecuteEvent;
use Yokai\Batch\JobExecution;

/**
 * BatchLogger allow to log with the jobExecutionLogger.
 *
 * Jobs can launch child jobs, so several executions can be running at the same time:
 * logs go to the logger of the innermost one, and go back to the enclosing one when it finishes.
 */
class BatchLogger extends AbstractLogger
{
    /**
     * Executions currently running, the innermost last.
     *
     * @var list<JobExecution>
     */
    private array $executions = [];

    /**
     * Remember the execution, logs now go to its logger
     */
    public function onPreExecute(PreExecuteEvent $event): void
    {
        $this->executions[] = $event->getExecution();
    }

    /**
     * Forget the execution, logs go back to the enclosing job (if any).
     * The execution is matched by identity (not just popped),
     * so that a missed post execute event cannot make another execution forgotten.
     */
    public function onPostExecute(PostExecuteEvent $event): void
    {
        $execution = $event->getExecution();
        for ($i = \count($this->executions) - 1; $i >= 0; --$i) {
            if ($this->executions[$i] === $execution) {
                \array_splice($this->executions, $i, 1);

                return;
            }
        }
    }

    /**
     * Log into the innermost running job execution, or with nullLogger if no job is running
     *
     * @param array<string, mixed> $context
     * @throws InvalidArgumentException
     */
    public function log($level, Stringable|string $message, array $context = []): void
    {
        $execution = $this->executions === [] ? null : $this->executions[\array_key_last($this->executions)];
        ($execution?->getLogger() ?? new NullLogger())->log($level, $message, $context);
    }
}
