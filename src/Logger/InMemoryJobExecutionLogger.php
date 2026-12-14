<?php

declare(strict_types=1);

namespace Yokai\Batch\Logger;

use Psr\Clock\ClockInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Yokai\Batch\Clock\DefaultTimezone;

/**
 * Default {@see JobExecutionLoggerInterface} implementation.
 *
 * Formats log messages and accumulates them in an in-memory string.
 * Use {@see NullJobExecutionLogger} to discard all logs, or implement
 * {@see JobExecutionLoggerInterface} yourself to write to a file, database, etc.
 */
final class InMemoryJobExecutionLogger extends AbstractLogger implements JobExecutionLoggerInterface
{
    private const LEVELS = [
        LogLevel::DEBUG => 'DEBUG',
        LogLevel::INFO => 'INFO',
        LogLevel::NOTICE => 'NOTICE',
        LogLevel::WARNING => 'WARNING',
        LogLevel::ERROR => 'ERROR',
        LogLevel::CRITICAL => 'CRITICAL',
        LogLevel::ALERT => 'ALERT',
        LogLevel::EMERGENCY => 'EMERGENCY',
    ];

    public function __construct(
        private readonly ClockInterface $clock,
        private string $logs = '',
    ) {
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->logs .= \sprintf(
            '[%s] %s: %s %s',
            $this->date(),
            \is_string($level) ? self::LEVELS[$level] ?? '' : '',
            $message,
            \json_encode($context, JSON_THROW_ON_ERROR),
        ) . \PHP_EOL;
    }

    public function getReference(): string
    {
        return $this->logs;
    }

    public function getLogs(): iterable
    {
        $content = $this->logs;
        if ($content === '') {
            return;
        }

        yield from \explode(\PHP_EOL, \rtrim($content, \PHP_EOL));
    }

    public function getLogsContent(): string
    {
        return $this->logs;
    }

    /**
     * The current date of the clock, written in the default timezone of PHP.
     */
    private function date(): string
    {
        return DefaultTimezone::now($this->clock)->format('Y-m-d H:i:s');
    }
}
