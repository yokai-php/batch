<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Test\Clock;

use DateTimeImmutable;
use Exception;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Test\Clock\FrozenClock;

final class FrozenClockTest extends TestCase
{
    public function testNowIsFrozen(): void
    {
        $clock = new FrozenClock($date = new DateTimeImmutable('2026-12-12 13:14:15'));

        self::assertSame($date, $clock->now());
        self::assertSame($date, $clock->now());
    }

    public function testSet(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15'));
        $clock->set($date = new DateTimeImmutable('2000-01-01 00:00:00'));

        self::assertSame($date, $clock->now());
    }

    public function testAdvance(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15'));

        $clock->advance('PT45S');
        self::assertEquals(new DateTimeImmutable('2026-12-12 13:15:00'), $clock->now());

        $clock->advance('P1DT1H');
        self::assertEquals(new DateTimeImmutable('2026-12-13 14:15:00'), $clock->now());
    }

    public function testAdvanceWithMalformedDuration(): void
    {
        $this->expectException(Exception::class);

        (new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15')))->advance('+5 seconds');
    }
}
