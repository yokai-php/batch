<?php

declare(strict_types=1);

namespace Yokai\Batch\Clock;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * This {@see ClockInterface} returns the current time of the system, in the default timezone of PHP.
 * It is the only place where the library reads the time from the system.
 */
final readonly class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
