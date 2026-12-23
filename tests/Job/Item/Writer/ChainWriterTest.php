<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\Writer\ChainWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;
use Yokai\Batch\Tests\Dummy\FailingComponent;

final class ChainWriterTest extends TestCase
{
    public function testWrite(): void
    {
        $chain = [
            new TestDebugWriter($writer1 = new InMemoryWriter()),
            new TestDebugWriter($writer2 = new InMemoryWriter()),
        ];

        $writer = new ChainWriter($chain);
        $writer->setJobExecution(JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->write([1, 2, 3]);
        $writer->write([4, 5, 6]);
        $writer->terminate(BatchStatus::Failed);

        self::assertSame([1, 2, 3, 4, 5, 6], $writer1->getItems());
        self::assertSame([1, 2, 3, 4, 5, 6], $writer2->getItems());

        foreach ($chain as $decorated) {
            $decorated->assertWasConfigured();
            $decorated->assertWasUsed();
            $decorated->assertWasTerminatedWith(BatchStatus::Failed);
        }
    }

    public function testEveryWriterReadsTheWholeBatch(): void
    {
        $writer = new ChainWriter([$writer1 = new InMemoryWriter(), $writer2 = new InMemoryWriter()]);
        $writer->setJobExecution(self::execution());
        $writer->initialize();

        $items = new ItemBatch();
        $items->add(250, 'a');
        $items->add(250, 'b');
        $writer->write($items);

        self::assertSame([['a', 'b']], $writer1->getBatchItems());
        self::assertSame([[250, 250]], $writer1->getBatchIndexes());
        self::assertSame([['a', 'b']], $writer2->getBatchItems());
        self::assertSame([[250, 250]], $writer2->getBatchIndexes());
    }

    public function testTerminateEveryWriterWhenOneFailsAfterSuccess(): void
    {
        $writer = new ChainWriter([
            $failing = new TestDebugWriter(new FailingComponent(terminate: true)),
            $following = new TestDebugWriter(new InMemoryWriter()),
        ]);
        $writer->setJobExecution(self::execution());
        $writer->initialize();

        try {
            $writer->terminate(BatchStatus::Completed);
            self::fail('The writer should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot terminate with Completed', $error->getMessage());
        }

        $failing->assertWasTerminatedWith(BatchStatus::Completed);
        $following->assertWasTerminatedWith(BatchStatus::Failed);
    }

    public function testTerminateEveryWriterWhenOneFailsAfterFailure(): void
    {
        $writer = new ChainWriter([
            $failing = new TestDebugWriter(new FailingComponent(terminate: true)),
            $following = new TestDebugWriter(new InMemoryWriter()),
        ]);
        $writer->setJobExecution($execution = self::execution());
        $writer->initialize();
        $writer->terminate(BatchStatus::Failed);

        $failing->assertWasTerminatedWith(BatchStatus::Failed);
        $following->assertWasTerminatedWith(BatchStatus::Failed);
        self::assertStringContainsString(
            'ERROR: An error occurred while terminating ' . TestDebugWriter::class . '.',
            $execution->getLogger()->getLogsContent(),
        );
    }

    public function testTerminateInitializedWritersWhenOneFailsToInitialize(): void
    {
        $writer = new ChainWriter([
            $initialized = new TestDebugWriter(new InMemoryWriter()),
            $failing = new TestDebugWriter(new FailingComponent(initialize: true)),
            $following = new TestDebugWriter(new InMemoryWriter()),
        ]);
        $writer->setJobExecution(self::execution());

        try {
            $writer->initialize();
            self::fail('The writer should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot initialize', $error->getMessage());
        }

        $initialized->assertWasNotUsed(true, true);
        $initialized->assertWasTerminatedWith(BatchStatus::Failed);
        $failing->assertWasNotUsed(true, false);
        $following->assertWasNotUsed(false, false);
    }

    private static function execution(): JobExecution
    {
        return JobExecution::createRoot('123456789', 'export', new InMemoryJobExecutionLogger(new SystemClock()));
    }
}
