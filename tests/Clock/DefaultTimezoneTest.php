<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Clock;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\DefaultTimezone;
use Yokai\Batch\Test\Clock\FrozenClock;

final class DefaultTimezoneTest extends TestCase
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

    public function testNow(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC')));

        \date_default_timezone_set('Europe/Paris');
        $now = DefaultTimezone::now($clock);
        self::assertSame('Europe/Paris', $now->getTimezone()->getName());
        self::assertSame('2026-12-12 11:00:00', $now->format('Y-m-d H:i:s'));

        \date_default_timezone_set('America/New_York');
        self::assertSame('2026-12-12 05:00:00', DefaultTimezone::now($clock)->format('Y-m-d H:i:s'));
    }
}
