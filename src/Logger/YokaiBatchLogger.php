<?php

declare(strict_types=1);

namespace Yokai\Batch\Logger;

use Psr\Log\AbstractLogger;
use Stringable;
use Yokai\Batch\Event\PostExecuteEvent;
use Yokai\Batch\Event\PreExecuteEvent;
use Yokai\Batch\JobExecution;

/**
 * A logger that you can reference in service of your application.
 * It will try to log into the {@see JobExecutionLoggerInterface} if a job is running.
 *
 * Jobs can launch child jobs, so several executions can be running at the same time:
 * logs go to the logger of the innermost one, and go back to the enclosing one when it finishes.
 */
final class YokaiBatchLogger extends AbstractLogger
{
    /**
     * Executions currently running, the innermost last.
     *
     * @var list<JobExecution>
     */
    private array $executions = [];

    /**
     * When a job is about to start: remember its execution, logs now go to its logger.
     */
    public function onPreExecute(PreExecuteEvent $event): void
    {
        $this->executions[] = $event->getExecution();
    }

    /**
     * When a job just finished: forget its execution, logs go back to the enclosing job (if any).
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
     * Log into the innermost running job execution, do nothing if no job is running.
     */
    public function log($level, Stringable|string $message, array $context = []): void
    {
        $execution = $this->executions === [] ? null : $this->executions[\array_key_last($this->executions)];
        $execution?->getLogger()->log($level, $message, $context);
    }
}
