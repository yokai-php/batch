<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Logger;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Test\Clock\FrozenClock;

final class InMemoryJobExecutionLoggerTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = \date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        \date_default_timezone_set($this->timezone);
    }

    public function testLog(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15'));
        $logger = new InMemoryJobExecutionLogger($clock, "[2026-12-12 13:00:00] INFO: Restored []\n");

        $logger->debug('First', ['foo' => 'bar']);
        $clock->advance('PT5S');
        $logger->log('unknown', 'Second');

        $expected = [
            '[2026-12-12 13:00:00] INFO: Restored []',
            '[2026-12-12 13:14:15] DEBUG: First {"foo":"bar"}',
            '[2026-12-12 13:14:20] : Second []',
        ];
        self::assertSame($expected, \iterator_to_array($logger->getLogs()));
        self::assertSame(\implode(\PHP_EOL, $expected) . \PHP_EOL, $logger->getLogsContent());
        self::assertSame($logger->getLogsContent(), $logger->getReference());
    }

    public function testNoLogs(): void
    {
        $logger = new InMemoryJobExecutionLogger(new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15')));

        self::assertSame([], \iterator_to_array($logger->getLogs()));
        self::assertSame('', $logger->getLogsContent());
    }

    public function testDatesAreWrittenInTheDefaultTimezone(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15', new DateTimeZone('UTC')));
        $logger = new InMemoryJobExecutionLogger($clock);

        \date_default_timezone_set('Europe/Paris');
        $logger->info('In Paris');
        \date_default_timezone_set('America/New_York');
        $logger->info('In New York');

        self::assertSame(
            ['[2026-12-12 14:14:15] INFO: In Paris []', '[2026-12-12 08:14:15] INFO: In New York []'],
            \iterator_to_array($logger->getLogs()),
        );
    }
}
