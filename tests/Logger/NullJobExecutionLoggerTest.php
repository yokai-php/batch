<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Logger;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Logger\NullJobExecutionLogger;

final class NullJobExecutionLoggerTest extends TestCase
{
    public function testLogsAreDiscarded(): void
    {
        $logger = new NullJobExecutionLogger();
        $logger->info('Discarded message');
        $logger->error('Discarded error', ['context' => 'discarded']);

        self::assertSame('', $logger->getReference());
        self::assertSame([], [...$logger->getLogs()]);
        self::assertSame('', $logger->getLogsContent());
    }
}
