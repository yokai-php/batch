<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer;

use ArrayIterator;
use DateTime;
use DateTimeImmutable;
use IteratorIterator;
use PHPUnit\Framework\TestCase;
use Throwable;
use Traversable;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Finder\ClassMapFinder;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\Writer\RoutingWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Finder\DummyFinder;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;
use Yokai\Batch\Test\Job\Item\Writer\TestDebugWriter;
use Yokai\Batch\Tests\Dummy\FailingComponent;

final class RoutingWriterTest extends TestCase
{
    public function test(): void
    {
        $datesWriter = new TestDebugWriter($datesWriterInner = new InMemoryWriter());
        $traversableWriter = new TestDebugWriter($traversableWriterInner = new InMemoryWriter());
        $notCalledWriter = new TestDebugWriter($notCalledWriterInner = new InMemoryWriter());
        $defaultWriter = new TestDebugWriter($defaultWriterInner = new InMemoryWriter());
        $writer = new RoutingWriter(new ClassMapFinder([
            DateTime::class => $datesWriter,
            DateTimeImmutable::class => $datesWriter,
            Traversable::class => $traversableWriter,
            Throwable::class => $notCalledWriter,
        ], $defaultWriter));

        $jobExecution = JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger());

        $writer->setJobExecution($jobExecution);
        $writer->initialize();
        $writer->write([
            $january = new DateTime('2021-01-01'),
            $february = new DateTimeImmutable('2021-02-01'),
            $march = '2021-03-01',
            $april = new DateTime('2021-04-01'),
            $may = new DateTimeImmutable('2021-05-01'),
            $june = '2021-06-01',
            $julyToSeptember = new ArrayIterator(['2021-07-01', '2021-08-01', '2021-09-01']),
            $october = new DateTime('2021-10-01'),
            $novemberAndDecember = new IteratorIterator(new ArrayIterator(['2021-11-01', '2021-12-01'])),
        ]);
        $writer->terminate(BatchStatus::Completed);

        self::assertSame([$january, $february, $april, $may, $october], $datesWriterInner->getItems());
        self::assertSame([$julyToSeptember, $novemberAndDecember], $traversableWriterInner->getItems());
        self::assertSame([], $notCalledWriterInner->getItems());
        self::assertSame([$march, $june], $defaultWriterInner->getItems());

        $datesWriter->assertWasConfigured();
        $datesWriter->assertWasUsed();
        $traversableWriter->assertWasConfigured();
        $traversableWriter->assertWasUsed();
        $notCalledWriter->assertWasNotConfigured();
        $notCalledWriter->assertWasNotUsed();
        $defaultWriter->assertWasConfigured();
        $defaultWriter->assertWasUsed();
    }

    public function testTerminateOnlyInitializedWriters(): void
    {
        $usedWriter = new TestDebugWriter(new InMemoryWriter());
        $failingWriter = new TestDebugWriter(new FailingComponent(initialize: true));
        $notCalledWriter = new TestDebugWriter(new InMemoryWriter());
        $writer = new RoutingWriter(new ClassMapFinder([
            DateTime::class => $failingWriter,
            Throwable::class => $notCalledWriter,
        ], $usedWriter));

        $writer->setJobExecution(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->write(['2021-01-01']);

        try {
            $writer->write([new DateTime('2021-01-01')]);
            self::fail('The writer should have failed');
        } catch (\RuntimeException $error) {
            self::assertSame('Cannot initialize', $error->getMessage());
        }
        $writer->terminate(BatchStatus::Failed);

        $usedWriter->assertWasUsed();
        $usedWriter->assertWasTerminatedWith(BatchStatus::Failed);
        $failingWriter->assertWasNotUsed(true, false);
        $notCalledWriter->assertWasNotUsed(false, false);

        // terminating twice does nothing
        $writer->terminate(BatchStatus::Failed);
        $usedWriter->assertWasTerminatedWith(BatchStatus::Failed);
    }

    public function testTerminateEveryWriterWhenOneFails(): void
    {
        $failingWriter = new TestDebugWriter(new FailingComponent(terminate: true));
        $otherWriter = new TestDebugWriter(new InMemoryWriter());
        $writer = new RoutingWriter(new ClassMapFinder([DateTime::class => $failingWriter], $otherWriter));

        $writer->setJobExecution(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->write([new DateTime('2021-01-01'), '2021-01-01']);

        try {
            $writer->terminate(BatchStatus::Completed);
            self::fail('The writer should have failed');
        } catch (\RuntimeException $error) {
            self::assertSame('Cannot terminate with Completed', $error->getMessage());
        }

        $failingWriter->assertWasTerminatedWith(BatchStatus::Completed);
        $otherWriter->assertWasTerminatedWith(BatchStatus::Failed);
    }

    public function testKeepIndexes(): void
    {
        $datesWriter = new InMemoryWriter();
        $defaultWriter = new InMemoryWriter();
        $writer = new RoutingWriter(new ClassMapFinder([DateTime::class => $datesWriter], $defaultWriter));
        $writer->setJobExecution(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $writer->initialize();

        $items = new ItemBatch();
        $items->add(250, $january = new DateTime('2021-01-01'));
        $items->add('feb', '2021-02-01');
        $items->add(250, $march = new DateTime('2021-03-01'));
        $items->add(12, '2021-04-01');
        $writer->write($items);

        self::assertSame([[$january, $march]], $datesWriter->getBatchItems());
        self::assertSame([[250, 250]], $datesWriter->getBatchIndexes());
        self::assertSame([['2021-02-01', '2021-04-01']], $defaultWriter->getBatchItems());
        self::assertSame([['feb', 12]], $defaultWriter->getBatchIndexes());
    }

    /**
     * Finder must return ItemProcessorInterface, otherwise an exception will be thrown.
     */
    public function testMisconfiguredFinder(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $writer = new RoutingWriter(new DummyFinder(new \stdClass()));
        $writer->write(['anything']);
    }
}
