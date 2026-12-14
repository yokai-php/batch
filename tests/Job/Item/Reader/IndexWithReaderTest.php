<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Reader;

use ArrayIterator;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\Reader\IndexWithReader;
use Yokai\Batch\Job\Item\Reader\StaticIterableReader;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Job\Item\Reader\TestDebugReader;

final class IndexWithReaderTest extends TestCase
{
    #[DataProvider('provider')]
    public function test(callable $factory, array $expected): void
    {
        /** @var IndexWithReader $reader */
        /** @var TestDebugReader $decorated */
        [$reader, $decorated] = $factory();
        $reader->setJobExecution(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $reader->initialize();

        $actual = [];
        foreach ($reader->read() as $index => $item) {
            $actual[$index] = $item;
        }

        $reader->terminate(BatchStatus::Completed);

        self::assertSame($expected, $actual);

        $decorated->assertWasConfigured();
        $decorated->assertWasUsed();
    }

    public static function provider(): Generator
    {
        $john = ['name' => 'John', 'location' => 'Washington'];
        $marie = ['name' => 'Marie', 'location' => 'London'];
        yield 'Index with array key' => [
            fn() => [IndexWithReader::withArrayKey(
                $decorated = new TestDebugReader(new StaticIterableReader([$john, $marie])),
                'name',
            ), $decorated],
            ['John' => $john, 'Marie' => $marie],
        ];

        $john = (object)$john;
        $marie = (object)$marie;
        yield 'Index with object property' => [
            fn() => [IndexWithReader::withProperty(
                $decorated = new TestDebugReader(new StaticIterableReader([$john, $marie])),
                'name',
            ), $decorated],
            ['John' => $john, 'Marie' => $marie],
        ];

        $three = new ArrayIterator([1, 2, 3]);
        $six = new ArrayIterator([1, 2, 3, 4, 5, 6]);
        yield 'Index with object method' => [
            fn() => [IndexWithReader::withGetter(
                $decorated = new TestDebugReader(new StaticIterableReader([$three, $six])),
                'count',
            ), $decorated],
            [3 => $three, 6 => $six],
        ];

        yield 'Index with arbitrary closure' => [
            fn() => [new IndexWithReader(
                $decorated = new TestDebugReader(new StaticIterableReader([1, 2, 3])),
                fn(int $value) => $value * $value,
            ), $decorated],
            [1 => 1, 4 => 2, 9 => 3],
        ];
    }
}
