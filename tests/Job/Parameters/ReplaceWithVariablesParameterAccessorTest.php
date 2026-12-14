<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Parameters;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Job\Parameters\ReplaceWithVariablesParameterAccessor;
use Yokai\Batch\Job\Parameters\StaticValueParameterAccessor;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Clock\FrozenClock;

final class ReplaceWithVariablesParameterAccessorTest extends TestCase
{
    public function test(): void
    {
        $accessor = new ReplaceWithVariablesParameterAccessor(
            new StaticValueParameterAccessor('{job}/{id}/{date}/{seed}'),
            new SystemClock(),
        );

        $execution = JobExecution::createRoot('123', 'testing-1', new NullJobExecutionLogger());
        $execution->setStartTime(new DateTimeImmutable('2021-07-15 11:07:28'));
        self::assertMatchesRegularExpression(
            '~^testing-1/123/20210715110728/[a-z0-9]{13}$~',
            $accessor->get($execution),
        );

        $execution = JobExecution::createRoot('456', 'testing-2', new NullJobExecutionLogger());
        $execution->setStartTime(new DateTimeImmutable('1986-11-17 22:30:58'));
        self::assertMatchesRegularExpression(
            '~^testing-2/456/19861117223058/[a-z0-9]{13}$~',
            $accessor->get($execution),
        );
    }

    public function testDateOfAnExecutionNotStarted(): void
    {
        $accessor = new ReplaceWithVariablesParameterAccessor(
            new StaticValueParameterAccessor('{date}'),
            new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15')),
        );

        self::assertSame(
            '20261212131415',
            $accessor->get(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger())),
        );

        // the date is written in the default timezone of PHP, whatever the timezone of the clock
        $timezone = \date_default_timezone_get();
        \date_default_timezone_set('Europe/Paris');

        try {
            $accessor = new ReplaceWithVariablesParameterAccessor(
                new StaticValueParameterAccessor('{date}'),
                new FrozenClock(new DateTimeImmutable('2026-12-12 13:14:15', new \DateTimeZone('UTC'))),
            );
            self::assertSame(
                '20261212141415',
                $accessor->get(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger())),
            );
        } finally {
            \date_default_timezone_set($timezone);
        }
    }

    public function testConstructorOverride(): void
    {
        $accessor = new ReplaceWithVariablesParameterAccessor(
            new StaticValueParameterAccessor('{job}/{id}/{date}/{seed}/{extra}'),
            new SystemClock(),
            [
                '{job}' => 'job overridden',
                '{id}' => 'id overridden',
                '{date}' => 'date overridden',
                '{seed}' => 'seed overridden',
                '{extra}' => 'extra',
            ],
        );

        $execution = JobExecution::createRoot('123', 'testing-1', new NullJobExecutionLogger());
        $execution->setStartTime(new DateTimeImmutable('2021-07-15 11:07:28'));
        self::assertSame(
            'job overridden/id overridden/date overridden/seed overridden/extra',
            $accessor->get($execution),
        );

        $execution = JobExecution::createRoot('456', 'testing-2', new NullJobExecutionLogger());
        $execution->setStartTime(new DateTimeImmutable('1986-11-17 22:30:58'));
        self::assertSame(
            'job overridden/id overridden/date overridden/seed overridden/extra',
            $accessor->get($execution),
        );
    }

    public function testNoPlaceholders(): void
    {
        $accessor = new ReplaceWithVariablesParameterAccessor(
            new StaticValueParameterAccessor('string without placeholder'),
            new SystemClock(),
        );

        self::assertSame(
            'string without placeholder',
            $accessor->get(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger())),
        );
    }

    public function testNotString(): void
    {
        $accessor = new ReplaceWithVariablesParameterAccessor(
            new StaticValueParameterAccessor(1042),
            new SystemClock(),
        );

        self::assertSame(
            1042,
            $accessor->get(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger())),
        );
    }
}
