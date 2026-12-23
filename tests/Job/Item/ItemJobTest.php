<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item;

use ArrayIterator;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Job\Item\Exception\SkipItemException;
use Yokai\Batch\Job\Item\ExpandProcessedItem;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\ItemJob;
use Yokai\Batch\Job\Item\ItemProcessorInterface;
use Yokai\Batch\Job\Item\ItemReaderInterface;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\Item\Processor\CallbackProcessor;
use Yokai\Batch\Job\Item\Processor\NullProcessor;
use Yokai\Batch\Job\Item\Reader\CallbackReader;
use Yokai\Batch\Job\Item\Reader\StaticIterableReader;
use Yokai\Batch\Job\Item\Writer\CallbackWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Storage\NullJobExecutionStorage;
use Yokai\Batch\Test\Job\Item\Processor\TestDebugProcessor;
use Yokai\Batch\Test\Job\Item\Reader\TestDebugReader;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;
use Yokai\Batch\Tests\Dummy\FailingComponent;

final class ItemJobTest extends TestCase
{
    public function testExecute(): void
    {
        $reader = new TestDebugReader(
            new StaticIterableReader([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]),
        );
        $processor = new TestDebugProcessor(
            new CallbackProcessor(function (int|null $item) {
                if ($item > 9) {
                    throw SkipItemException::withWarning(
                        $item,
                        'Item is greater than 9 got ' . $item,
                        ['context' => 'phpunit'],
                    );
                }

                return $item * 10;
            }),
        );

        $debugWriter = new TestDebugWriter($writer = new InMemoryWriter());

        $job = new ItemJob(4, $reader, $processor, $debugWriter, new NullJobExecutionStorage());
        $job->execute(
            $execution = JobExecution::createRoot(
                '123456789',
                'export',
                new InMemoryJobExecutionLogger(new SystemClock())
            ),
        );

        self::assertSame([10, 20, 30, 40, 50, 60, 70, 80, 90], $writer->getItems());
        self::assertSame([[10, 20, 30, 40], [50, 60, 70, 80], [90]], $writer->getBatchItems());

        self::assertSame(12, $execution->getSummary()->get('read'), '12 items were read');
        self::assertSame(9, $execution->getSummary()->get('processed'), '9 items were processed');
        self::assertSame(3, $execution->getSummary()->get('skipped'), '3 items were skipped');
        self::assertSame(9, $execution->getSummary()->get('write'), '9 items were write');

        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString('DEBUG: Skipping item 9. {"context":"phpunit","item":10}', $logs);
        self::assertStringContainsString('DEBUG: Skipping item 10. {"context":"phpunit","item":11}', $logs);
        self::assertStringContainsString('DEBUG: Skipping item 11. {"context":"phpunit","item":12}', $logs);

        $warnings = $execution->getWarnings();
        self::assertCount(3, $warnings);
        foreach ([[0, 9, 10], [1, 10, 11], [2, 11, 12]] as [$warningIdx, $itemIdx, $paramValue]) {
            self::assertSame('Item is greater than 9 got ' . $paramValue, $warnings[$warningIdx]->getMessage());
            self::assertSame(['itemIndex' => $itemIdx, 'item' => $paramValue], $warnings[$warningIdx]->getContext());
        }

        $reader->assertWasConfigured();
        $reader->assertWasUsed();

        $processor->assertWasConfigured();
        $processor->assertWasUsed();

        $debugWriter->assertWasConfigured();
        $debugWriter->assertWasUsed();

        $reader->assertWasTerminatedWith(BatchStatus::Completed);
        $processor->assertWasTerminatedWith(BatchStatus::Completed);
        $debugWriter->assertWasTerminatedWith(BatchStatus::Completed);
    }

    public function testExecuteWithoutItems(): void
    {
        $job = new ItemJob(
            4,
            $reader = new TestDebugReader(new StaticIterableReader([])),
            $processor = new TestDebugProcessor(new NullProcessor()),
            $writer = new TestDebugWriter($inner = new InMemoryWriter()),
            new NullJobExecutionStorage(),
        );

        $job->execute(self::execution());

        self::assertSame([], $inner->getBatchItems());
        $reader->assertWasTerminatedWith(BatchStatus::Completed);
        $processor->assertWasNotUsed(true, true);
        $processor->assertWasTerminatedWith(BatchStatus::Completed);
        $writer->assertWasNotUsed(true, true);
        $writer->assertWasTerminatedWith(BatchStatus::Completed);
    }

    /**
     * @param Closure(TestDebugReader, TestDebugProcessor, TestDebugWriter): void $assertUsage
     */
    #[DataProvider('failingComponent')]
    public function testTerminateComponentsWhenExecutionFails(
        ItemReaderInterface $reader,
        ItemProcessorInterface $processor,
        ItemWriterInterface $writer,
        Closure $assertUsage,
    ): void {
        $job = new ItemJob(
            2,
            $debugReader = new TestDebugReader($reader),
            $debugProcessor = new TestDebugProcessor($processor),
            $debugWriter = new TestDebugWriter($writer),
            new NullJobExecutionStorage(),
        );

        $error = null;

        try {
            $job->execute(self::execution());
        } catch (Throwable $error) {
        }

        self::assertInstanceOf(RuntimeException::class, $error);
        self::assertSame('Component failed', $error->getMessage());
        $assertUsage($debugReader, $debugProcessor, $debugWriter);
        $debugReader->assertWasTerminatedWith(BatchStatus::Failed);
        $debugProcessor->assertWasTerminatedWith(BatchStatus::Failed);
        $debugWriter->assertWasTerminatedWith(BatchStatus::Failed);
    }

    public static function failingComponent(): \Generator
    {
        $fail = fn() => throw new RuntimeException('Component failed');
        $failOnThirdItem = function () {
            yield 1;
            yield 2;
            yield 3;

            throw new RuntimeException('Component failed');
        };

        yield 'Reader fails' => [
            new CallbackReader($failOnThirdItem),
            new NullProcessor(),
            new InMemoryWriter(),
            function (TestDebugReader $reader, TestDebugProcessor $processor, TestDebugWriter $writer) {
                $reader->assertWasUsed();
                $processor->assertWasUsed();
                $writer->assertWasUsed();
            },
        ];
        yield 'Processor fails' => [
            new StaticIterableReader([1, 2, 3]),
            new CallbackProcessor($fail),
            new InMemoryWriter(),
            function (TestDebugReader $reader, TestDebugProcessor $processor, TestDebugWriter $writer) {
                $reader->assertWasUsed();
                $processor->assertWasUsed();
                $writer->assertWasNotUsed(true, true);
            },
        ];
        yield 'Writer fails' => [
            new StaticIterableReader([1, 2, 3]),
            new NullProcessor(),
            new CallbackWriter($fail),
            function (TestDebugReader $reader, TestDebugProcessor $processor, TestDebugWriter $writer) {
                $reader->assertWasUsed();
                $processor->assertWasUsed();
                $writer->assertWasUsed();
            },
        ];
    }

    public function testTerminateOnlyInitializedComponentsWhenInitializationFails(): void
    {
        $job = new ItemJob(
            2,
            $reader = new TestDebugReader(new StaticIterableReader([1, 2, 3])),
            $processor = new TestDebugProcessor(new FailingComponent(initialize: true)),
            $writer = new TestDebugWriter(new InMemoryWriter()),
            new NullJobExecutionStorage(),
        );

        try {
            $job->execute(self::execution());
            self::fail('The job should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot initialize', $error->getMessage());
        }

        $reader->assertWasNotUsed(true, true);
        $reader->assertWasTerminatedWith(BatchStatus::Failed);
        // initialized, but initialization failed: the processor released what it acquired itself
        $processor->assertWasNotUsed(true, false);
        $writer->assertWasNotConfigured();
        $writer->assertWasNotUsed(false, false);
    }

    public function testFailWhenTerminationFailsAfterSuccess(): void
    {
        $job = new ItemJob(
            2,
            $reader = new TestDebugReader(new StaticIterableReader([1, 2, 3])),
            $processor = new TestDebugProcessor(new FailingComponent(terminate: true)),
            $writer = new TestDebugWriter($inner = new InMemoryWriter()),
            new NullJobExecutionStorage(),
        );

        try {
            $job->execute($execution = self::execution());
            self::fail('The job should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot terminate with Completed', $error->getMessage());
        }

        self::assertSame([[1, 2], [3]], $inner->getBatchItems());
        $reader->assertWasTerminatedWith(BatchStatus::Completed);
        $processor->assertWasTerminatedWith(BatchStatus::Completed);
        // the job will fail: following components are told so
        $writer->assertWasTerminatedWith(BatchStatus::Failed);
        self::assertStringNotContainsString('An error occurred', $execution->getLogger()->getLogsContent());
    }

    public function testLogErrorsWhenTerminationFailsAfterAnotherError(): void
    {
        $job = new ItemJob(
            2,
            $reader = new TestDebugReader(new FailingComponent(terminate: true)),
            $processor = new TestDebugProcessor(new FailingComponent(terminate: true)),
            $writer = new TestDebugWriter(new CallbackWriter(fn() => throw new LogicException('Cannot write'))),
            new NullJobExecutionStorage(),
        );

        try {
            $job->execute($execution = self::execution());
            self::fail('The job should have failed');
        } catch (LogicException $error) {
            self::assertSame('Cannot write', $error->getMessage());
        }

        $reader->assertWasTerminatedWith(BatchStatus::Failed);
        $processor->assertWasTerminatedWith(BatchStatus::Failed);
        $writer->assertWasTerminatedWith(BatchStatus::Failed);
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString(
            'ERROR: An error occurred while terminating ' . TestDebugReader::class . '.',
            $logs,
        );
        self::assertStringContainsString(
            'ERROR: An error occurred while terminating ' . TestDebugProcessor::class . '.',
            $logs,
        );
        self::assertStringContainsString('Cannot terminate with Failed', $logs);
    }

    public function testTerminateFailingAfterSuccessDoesNotHideFollowingErrors(): void
    {
        $job = new ItemJob(
            2,
            new FailingComponent(terminate: true),
            $processor = new TestDebugProcessor(new FailingComponent(terminate: true)),
            new InMemoryWriter(),
            new NullJobExecutionStorage(),
        );

        try {
            $job->execute($execution = self::execution());
            self::fail('The job should have failed');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot terminate with Completed', $error->getMessage());
        }

        $processor->assertWasTerminatedWith(BatchStatus::Failed);
        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringContainsString(
            'ERROR: An error occurred while terminating ' . TestDebugProcessor::class . '.',
            $logs,
        );
        self::assertStringContainsString('Cannot terminate with Failed', $logs);
    }

    #[DataProvider('expand')]
    public function testWithExpandItem(Closure $callback): void
    {
        $job = new ItemJob(
            4,
            new StaticIterableReader(['eggplant', 'tomato', 'avocado']),
            new CallbackProcessor($callback),
            $writer = new InMemoryWriter(),
            new NullJobExecutionStorage(),
        );

        $job->execute(
            $execution = JobExecution::createRoot('123456', 'testing', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );

        self::assertSame(
            [
                'fruit:eggplant',
                'vegetable:eggplant',
                'fruit:tomato',
                'vegetable:tomato',
                'fruit:avocado',
                'vegetable:avocado',
            ],
            $writer->getItems(),
        );
        self::assertSame(3, $execution->getSummary()->get('read'));
        self::assertSame(3, $execution->getSummary()->get('processed'));
        self::assertSame(6, $execution->getSummary()->get('write'));
    }

    public function testWriteItemsWithTheirReadIndex(): void
    {
        $reader = function () {
            yield 10 => 'ten';
            yield 'eleven' => 'skipped';
            yield 'twelve' => 'twelve';
            yield '13' => 'thirteen';
            yield 10 => 'ten again';
            yield 14 => 'expanded';
            yield 15 => 'fifteen';
        };
        $job = new ItemJob(
            3,
            new CallbackReader($reader),
            new CallbackProcessor(fn(string $item) => match ($item) {
                'skipped' => throw SkipItemException::justSkip($item),
                'expanded' => new ExpandProcessedItem(['expanded 1', 'expanded 2', 'expanded 3']),
                default => $item,
            }),
            $writer = new TestDebugWriter($inner = new InMemoryWriter()),
            new NullJobExecutionStorage(),
        );

        $job->execute($execution = self::execution());

        // every item is written, with the index it had in the reader, even repeated, even expanded
        self::assertSame(
            [
                ['ten', 'twelve', 'thirteen'],
                ['ten again', 'expanded 1', 'expanded 2'],
                ['expanded 3', 'fifteen'],
            ],
            $inner->getBatchItems(),
        );
        self::assertSame([[10, 'twelve', '13'], [10, 14, 14], [14, 15]], $inner->getBatchIndexes());
        self::assertSame(8, $execution->getSummary()->get('write'));
    }

    public function testItemJobWritesAnItemBatch(): void
    {
        $batches = [];
        $job = new ItemJob(
            2,
            new StaticIterableReader([1, 2, 3]),
            new NullProcessor(),
            new CallbackWriter(function (iterable $items) use (&$batches) {
                $batches[] = $items;
            }),
            new NullJobExecutionStorage(),
        );

        $job->execute(self::execution());

        self::assertCount(2, $batches);
        self::assertInstanceOf(ItemBatch::class, $batches[0]);
        self::assertInstanceOf(ItemBatch::class, $batches[1]);
        // a new batch each time: the writer may keep it
        self::assertSame([1, 2], \iterator_to_array($batches[0], false));
        self::assertSame([3], \iterator_to_array($batches[1], false));
    }

    public function testWriteCountIsTheNumberOfItemsGivenToTheWriter(): void
    {
        $job = new ItemJob(
            2,
            new StaticIterableReader([1, 2, 3]),
            new NullProcessor(),
            new CallbackWriter(function (ItemBatch $items) {
                $items->add(99, 'added by the writer');
            }),
            new NullJobExecutionStorage(),
        );

        $job->execute($execution = self::execution());

        self::assertSame(3, $execution->getSummary()->get('write'));
    }

    public function testInvalidReadIndexType(): void
    {
        $reader = function () {
            yield null => 'item';
        };
        $job = new ItemJob(
            2,
            new CallbackReader($reader),
            new NullProcessor(),
            $writer = new TestDebugWriter(new InMemoryWriter()),
            new NullJobExecutionStorage(),
        );

        try {
            $job->execute(self::execution());
            self::fail('The job should have failed');
        } catch (UnexpectedValueException $error) {
            self::assertSame(
                'The item reader must yield int or string keys, the index of each item.'
                . ' Expecting argument to be string|int, but got null.',
                $error->getMessage(),
            );
        }

        $writer->assertWasNotUsed(true, true);
    }

    private static function execution(): JobExecution
    {
        return JobExecution::createRoot('123456', 'testing', new InMemoryJobExecutionLogger(new SystemClock()));
    }

    public static function expand(): \Generator
    {
        yield [
            fn($item) => new ExpandProcessedItem(['fruit:' . $item, 'vegetable:' . $item]),
        ];
        yield [
            fn($item) => new ExpandProcessedItem(new ArrayIterator(['fruit:' . $item, 'vegetable:' . $item])),
        ];
        yield [
            function ($item) {
                $generator = function () use ($item) {
                    yield 'fruit:' . $item;
                    yield 'vegetable:' . $item;
                };

                return new ExpandProcessedItem($generator());
            },
        ];
    }
}
