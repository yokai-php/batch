<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Job\Item\Exception\SkipItemException;
use Yokai\Batch\Job\Item\ItemJob;
use Yokai\Batch\Job\Item\Processor\CallbackProcessor;
use Yokai\Batch\Job\Item\Processor\NullProcessor;
use Yokai\Batch\Job\Item\Reader\StaticIterableReader;
use Yokai\Batch\Job\Item\Writer\TransformingWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Storage\NullJobExecutionStorage;
use Yokai\Batch\Test\Job\Item\Processor\TestDebugProcessor;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;
use Yokai\Batch\Tests\Dummy\FailingComponent;

final class TransformingWriterTest extends TestCase
{
    public function test(): void
    {
        $writer = new TransformingWriter(
            $debugProcessor = new TestDebugProcessor(new CallbackProcessor(fn(string $string) => \strtoupper($string))),
            $debugWriter = new TestDebugWriter($innerWriter = new InMemoryWriter()),
        );

        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.transforming_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );
        $writer->initialize();
        $writer->write(['one', 'two', 'three']);
        $writer->terminate(BatchStatus::Stopped);

        $debugProcessor->assertWasConfigured();
        $debugProcessor->assertWasUsed();
        $debugProcessor->assertWasTerminatedWith(BatchStatus::Stopped);
        $debugWriter->assertWasConfigured();
        $debugWriter->assertWasUsed();
        $debugWriter->assertWasTerminatedWith(BatchStatus::Stopped);
        self::assertSame(['ONE', 'TWO', 'THREE'], $innerWriter->getItems());
    }

    public function testSkipItems(): void
    {
        $writer = new TransformingWriter(
            $debugProcessor = new TestDebugProcessor(
                new CallbackProcessor(
                    fn($item) => throw SkipItemException::withWarning($item, 'Skipped for test purpose'),
                ),
            ),
            $debugWriter = new TestDebugWriter($innerWriter = new InMemoryWriter()),
        );

        $writer->setJobExecution(
            $execution = JobExecution::createRoot('123', 'test.transforming_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );
        $writer->initialize();
        $writer->write(['one', 'two', 'three']);
        $writer->terminate(BatchStatus::Completed);

        $debugProcessor->assertWasConfigured();
        $debugProcessor->assertWasUsed();
        $debugWriter->assertWasConfigured();
        $debugWriter->assertWasNotUsed(true, true);
        self::assertSame([], $innerWriter->getItems());
        // provided with a list, the index is the position in the list
        self::assertCount(3, $warnings = $execution->getWarnings());
        self::assertSame('Skipped for test purpose', $warnings[0]->getMessage());
        self::assertSame(['itemIndex' => 0, 'item' => 'one'], $warnings[0]->getContext());
        self::assertSame('Skipped for test purpose', $warnings[1]->getMessage());
        self::assertSame(['itemIndex' => 1, 'item' => 'two'], $warnings[1]->getContext());
        self::assertSame('Skipped for test purpose', $warnings[2]->getMessage());
        self::assertSame(['itemIndex' => 2, 'item' => 'three'], $warnings[2]->getContext());
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('Skipping item in writer transformation 0.', $logs);
        self::assertStringContainsString('Skipping item in writer transformation 1.', $logs);
        self::assertStringContainsString('Skipping item in writer transformation 2.', $logs);
    }

    public function testSkipItemsReportsTheReadIndexInAnItemJob(): void
    {
        $job = new ItemJob(
            100,
            new StaticIterableReader(\range(0, 299)),
            new NullProcessor(),
            new TransformingWriter(
                new CallbackProcessor(fn(int $item) => match ($item) {
                    250 => throw SkipItemException::onError($item, new RuntimeException('Cannot transform')),
                    default => $item * 10,
                }),
                $innerWriter = new InMemoryWriter(),
            ),
            new NullJobExecutionStorage(),
        );

        $job->execute(
            $execution = JobExecution::createRoot('123', 'test.transforming_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            )),
        );

        self::assertCount(1, $warnings = $execution->getWarnings());
        self::assertSame(250, $warnings[0]->getContext()['itemIndex']);
        self::assertSame(250, $warnings[0]->getContext()['item']);
        self::assertStringContainsString(
            'Skipping item in writer transformation 250.',
            $execution->getLogger()->getLogsContent(),
        );
        // transformed items keep their read index
        [, , $lastBatchIndexes] = $innerWriter->getBatchIndexes();
        self::assertSame([...\range(200, 249), ...\range(251, 299)], $lastBatchIndexes);
        self::assertSame(299 * 10, $innerWriter->getItems()[298]);
    }

    public function testInvalidIndexType(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Expecting argument to be string|int, but got null.');

        $writer = new TransformingWriter(new NullProcessor(), new InMemoryWriter());
        $generator = function () {
            yield null => null;
        };

        $writer->write($generator());
    }

    public function testTerminateProcessorWhenWriterFailsToInitialize(): void
    {
        $writer = new TransformingWriter(
            $debugProcessor = new TestDebugProcessor(new NullProcessor()),
            $debugWriter = new TestDebugWriter(new FailingComponent(initialize: true)),
        );
        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.transforming_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );

        try {
            $writer->initialize();
            self::fail('The writer should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot initialize', $error->getMessage());
        }

        $debugProcessor->assertWasTerminatedWith(BatchStatus::Failed);
        $debugWriter->assertWasNotUsed(true, false);
    }

    public function testTerminateWriterWhenProcessorFailsToTerminate(): void
    {
        $writer = new TransformingWriter(
            $debugProcessor = new TestDebugProcessor(new FailingComponent(terminate: true)),
            $debugWriter = new TestDebugWriter(new InMemoryWriter()),
        );
        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.transforming_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );
        $writer->initialize();

        try {
            $writer->terminate(BatchStatus::Completed);
            self::fail('The writer should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot terminate with Completed', $error->getMessage());
        }

        $debugProcessor->assertWasTerminatedWith(BatchStatus::Completed);
        $debugWriter->assertWasTerminatedWith(BatchStatus::Failed);
    }
}
