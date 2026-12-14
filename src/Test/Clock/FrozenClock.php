<?php

declare(strict_types=1);

namespace Yokai\Batch\Test\Clock;

use DateInterval;
use DateTimeImmutable;
use Exception;
use Psr\Clock\ClockInterface;

/**
 * This {@see ClockInterface} should be used in test to control the dates set by the library.
 * The time does not pass on its own: it only changes when you call {@see FrozenClock::set()}
 * or {@see FrozenClock::advance()}.
 */
final class FrozenClock implements ClockInterface
{
    public function __construct(
        private DateTimeImmutable $now,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    /**
     * Freeze the clock at another date.
     */
    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }

    /**
     * Move the clock forward by an ISO 8601 duration, for instance "PT5S" for 5 seconds or "P1D" for one day.
     *
     * @throws Exception If the duration is malformed.
     */
    public function advance(string $duration): void
    {
        $this->now = $this->now->add(new DateInterval($duration));
    }
}
