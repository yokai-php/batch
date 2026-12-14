<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Reader\Filesystem;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Exception\RuntimeException;
use Yokai\Batch\Job\Item\Reader\Filesystem\JsonLinesReader;
use Yokai\Batch\Job\Parameters\StaticValueParameterAccessor;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;

final class JsonLinesReaderTest extends TestCase
{
    public function testRead(): void
    {
        $reader = new JsonLinesReader(new StaticValueParameterAccessor(__DIR__ . '/fixtures/lines.jsonl'));
        $reader->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));

        self::assertSame(
            [
                ['object' => 'foo'],
                ['array', 'value'],
                'string',
                false,
                null,
                0,
            ],
            \iterator_to_array($reader->read()),
        );
    }

    public function testReadUnknownFile(): void
    {
        $this->expectException(RuntimeException::class);
        $reader = new JsonLinesReader(new StaticValueParameterAccessor(__DIR__ . '/fixtures/unknown-file.ext'));
        $reader->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));
        \iterator_to_array($reader->read());
    }

    public function testCloseFileWhenReadingStopsBeforeTheEnd(): void
    {
        $streams = \count(\get_resources('stream'));
        $reader = new JsonLinesReader(new StaticValueParameterAccessor(__DIR__ . '/fixtures/lines.jsonl'));
        $reader->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));

        $items = $reader->read();
        self::assertSame(['object' => 'foo'], $items->current());
        self::assertCount($streams + 1, \get_resources('stream'));

        // Non-regression: what happens when the job fails, the item job forgets the reader generator.
        // PHP would close the file of a destroyed generator anyway, the reader also does it in a finally block.
        unset($items);
        self::assertCount($streams, \get_resources('stream'));
    }
}
