<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Clock;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\SystemClock;

final class SystemClockTest extends TestCase
{
    public function testNow(): void
    {
        $before = new DateTimeImmutable();
        $now = (new SystemClock())->now();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual($after, $now);
        self::assertSame(\date_default_timezone_get(), $now->getTimezone()->getName());
    }
}
