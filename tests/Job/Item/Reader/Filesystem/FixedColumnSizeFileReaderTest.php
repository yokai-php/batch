<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Reader\Filesystem;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\Exception\RuntimeException;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Job\Item\Reader\Filesystem\FixedColumnSizeFileReader;
use Yokai\Batch\Job\Parameters\StaticValueParameterAccessor;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;

final class FixedColumnSizeFileReaderTest extends TestCase
{
    #[DataProvider('config')]
    public function test(array $columns, string $headersMode, array $expected): void
    {
        $execution = JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger());
        $reader = new FixedColumnSizeFileReader(
            $columns,
            new StaticValueParameterAccessor(__DIR__ . '/fixtures/fixed-column-size.txt'),
            $headersMode,
        );
        $reader->setJobExecution($execution);
        self::assertSame($expected, \iterator_to_array($reader->read()));
    }

    public function testInvalidHeaderMode(): void
    {
        $this->expectException(UnexpectedValueException::class);
        new FixedColumnSizeFileReader([10, 10], new StaticValueParameterAccessor(null), 'wrong header mode');
    }

    public function testFileNotFound(): void
    {
        $this->expectException(RuntimeException::class);
        $execution = JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger());
        $reader = new FixedColumnSizeFileReader(
            [10, 10],
            new StaticValueParameterAccessor(__DIR__ . '/fixtures/unknown-file.ext'),
        );
        $reader->setJobExecution($execution);
        \iterator_to_array($reader->read());
    }

    public static function config(): Generator
    {
        $columnsWithoutNames = [10, 9, 8, -1];
        $columnsWithNames = ['firstName' => 10, 'lastName' => 9, 'country' => 8, 'city' => -1];

        yield [
            $columnsWithoutNames,
            FixedColumnSizeFileReader::HEADERS_MODE_COMBINE,
            [
                ['firstName' => 'John', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'Washington'],
                ['firstName' => 'Jane', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'Seattle'],
                ['firstName' => 'Jack', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'San Francisco'],
            ],
        ];
        yield [
            $columnsWithNames,
            FixedColumnSizeFileReader::HEADERS_MODE_SKIP,
            [
                ['firstName' => 'John', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'Washington'],
                ['firstName' => 'Jane', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'Seattle'],
                ['firstName' => 'Jack', 'lastName' => 'Doe', 'country' => 'USA', 'city' => 'San Francisco'],
            ],
        ];
        yield [
            $columnsWithoutNames,
            FixedColumnSizeFileReader::HEADERS_MODE_NONE,
            [
                ['firstName', 'lastName', 'country', 'city'],
                ['John', 'Doe', 'USA', 'Washington'],
                ['Jane', 'Doe', 'USA', 'Seattle'],
                ['Jack', 'Doe', 'USA', 'San Francisco'],
            ],
        ];
        yield [
            $columnsWithoutNames,
            FixedColumnSizeFileReader::HEADERS_MODE_SKIP,
            [
                ['John', 'Doe', 'USA', 'Washington'],
                ['Jane', 'Doe', 'USA', 'Seattle'],
                ['Jack', 'Doe', 'USA', 'San Francisco'],
            ],
        ];
    }

    public function testCloseFileWhenReadingStopsBeforeTheEnd(): void
    {
        $streams = \count(\get_resources('stream'));
        $reader = new FixedColumnSizeFileReader(
            [10, 10],
            new StaticValueParameterAccessor(__DIR__ . '/fixtures/fixed-column-size.txt'),
        );
        $reader->setJobExecution(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));

        $items = $reader->read();
        $items->current();
        self::assertCount($streams + 1, \get_resources('stream'));

        // Non-regression: what happens when the job fails, the item job forgets the reader generator.
        // PHP would close the file of a destroyed generator anyway, the reader also does it in a finally block.
        unset($items);
        self::assertCount($streams, \get_resources('stream'));
    }
}
