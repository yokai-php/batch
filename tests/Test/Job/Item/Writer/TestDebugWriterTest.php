<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Test\Job\Item\Writer;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;

final class TestDebugWriterTest extends TestCase
{
    public function test(): void
    {
        $writer = new TestDebugWriter($innerWriter = new InMemoryWriter());
        $writer->assertWasNotConfigured();
        $writer->assertWasNotUsed();

        $writer->configure(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->write([1, 2, 3]);
        $writer->write([4, 5, 6]);
        self::assertSame([1, 2, 3, 4, 5, 6], $innerWriter->getItems());
        self::assertSame([[1, 2, 3], [4, 5, 6]], $innerWriter->getBatchItems());
        $writer->terminate(BatchStatus::Completed);

        $writer->assertWasConfigured();
        $writer->assertWasUsed();
        $writer->assertWasTerminatedWith(BatchStatus::Completed);
    }

    public function testTerminatedTwice(): void
    {
        $writer = new TestDebugWriter(new InMemoryWriter());
        $writer->configure(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->terminate(BatchStatus::Failed);
        $writer->terminate(BatchStatus::Failed);
        $writer->assertWasNotUsed(true, true);

        try {
            $writer->assertWasTerminatedWith(BatchStatus::Failed);
            self::fail('Terminated twice should not be accepted');
        } catch (AssertionFailedError $error) {
            self::assertStringContainsString('Element was not terminated once with Failed', $error->getMessage());
        }

        // initializing again forgets previous terminations
        $writer->initialize();
        $writer->assertWasNotUsed(true, false);
    }
}
