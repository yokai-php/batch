<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\Writer\ConditionalWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;

final class ConditionalWriterTest extends TestCase
{
    public function testWriteSomething(): void
    {
        $writer = new ConditionalWriter(
            fn(int $number) => ($number % 2) === 0,
            $debugWriter = new TestDebugWriter($memoryWriter = new InMemoryWriter()),
        );

        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.conditional_writer', new NullJobExecutionLogger())
        );
        $writer->initialize();
        $writer->write([1, 2, 3, 4, 5]);
        $writer->write([6, 7, 8]);
        $writer->terminate(BatchStatus::Completed);

        $debugWriter->assertWasConfigured();
        $debugWriter->assertWasUsed();
        $debugWriter->assertWasTerminatedWith(BatchStatus::Completed);
        self::assertSame([[2, 4], [6, 8]], $memoryWriter->getBatchItems());

        // terminating twice does nothing
        $writer->terminate(BatchStatus::Completed);
        $debugWriter->assertWasTerminatedWith(BatchStatus::Completed);
    }

    public function testTerminateWithStatus(): void
    {
        $writer = new ConditionalWriter(
            fn() => true,
            $debugWriter = new TestDebugWriter(new InMemoryWriter()),
        );

        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.conditional_writer', new NullJobExecutionLogger())
        );
        $writer->initialize();
        $writer->write([1]);
        $writer->terminate(BatchStatus::Failed);

        $debugWriter->assertWasTerminatedWith(BatchStatus::Failed);
    }

    public function testWriteNothing(): void
    {
        $writer = new ConditionalWriter(
            fn() => false,
            $debugWriter = new TestDebugWriter($memoryWriter = new InMemoryWriter()),
        );

        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.conditional_writer', new NullJobExecutionLogger())
        );
        $writer->initialize();
        $writer->write([1, 2, 3, 4, 5]);
        $writer->write([6, 7, 8]);
        $writer->terminate(BatchStatus::Completed);

        $debugWriter->assertWasNotConfigured();
        $debugWriter->assertWasNotUsed();
        self::assertSame([], $memoryWriter->getBatchItems());
    }

    public function testKeepIndexes(): void
    {
        $writer = new ConditionalWriter(
            fn(int $number) => ($number % 2) === 0,
            $memoryWriter = new InMemoryWriter(),
        );
        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.conditional_writer', new NullJobExecutionLogger())
        );
        $writer->initialize();

        $items = new ItemBatch();
        $items->add(250, 1);
        $items->add(250, 2);
        $items->add('three', 3);
        $items->add('four', 4);
        $writer->write($items);

        self::assertSame([[2, 4]], $memoryWriter->getBatchItems());
        self::assertSame([[250, 'four']], $memoryWriter->getBatchIndexes());
    }
}
