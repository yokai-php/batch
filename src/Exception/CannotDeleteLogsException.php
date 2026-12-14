<?php

declare(strict_types=1);

namespace Yokai\Batch\Exception;

use Throwable;

/**
 * Thrown by a {@see \Yokai\Batch\Factory\JobExecutionLoggerFactoryInterface}
 * when logs of a job execution exist, but cannot be deleted.
 */
final class CannotDeleteLogsException extends RuntimeException
{
    public function __construct(string $logsReference, Throwable|null $previous = null)
    {
        parent::__construct(\sprintf('Cannot delete logs "%s".', $logsReference), $previous);
    }
}
