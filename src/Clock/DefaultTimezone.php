<?php

declare(strict_types=1);

namespace Yokai\Batch\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The library sets dates in the default timezone of PHP, whatever the timezone of the {@see ClockInterface}.
 * Storages that write dates without their timezone (Doctrine DBAL for instance) read them back in this timezone.
 *
 * @internal
 */
final class DefaultTimezone
{
    /**
     * The current time of the clock, in the default timezone of PHP.
     */
    public static function now(ClockInterface $clock): DateTimeImmutable
    {
        return $clock->now()->setTimezone(new DateTimeZone(\date_default_timezone_get()));
    }
}
