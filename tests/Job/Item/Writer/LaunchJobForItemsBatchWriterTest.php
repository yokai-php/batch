<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Factory\JobExecutionLoggerFactory\InMemoryJobExecutionLoggerFactory;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\Writer\LaunchJobForItemsBatchWriter;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Serializer\JsonJobExecutionSerializer;
use Yokai\Batch\Test\Factory\SequenceJobExecutionIdGenerator;
use Yokai\Batch\Test\Launcher\BufferingJobLauncher;

final class LaunchJobForItemsBatchWriterTest extends TestCase
{
    public function testStaticParameter(): void
    {
        $writer = new LaunchJobForItemsBatchWriter(
            $launcher = new BufferingJobLauncher(new SequenceJobExecutionIdGenerator([
                '456',
                '789',
            ]), new SystemClock()),
            'test.launched_job',
            'itemsInLaunchedJob',
        );

        $writer->setJobExecution(
            $execution = JobExecution::createRoot('123', 'test.launch_for_items_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );
        $writer->write([1, 2]);
        $items = new ItemBatch();
        $items->add(250, 3);
        $items->add(250, 4);
        $writer->write($items);

        $executions = $launcher->getExecutions();
        self::assertCount(2, $executions);
        self::assertSame('456', $executions[0]->getId());
        self::assertSame('test.launched_job', $executions[0]->getJobName());
        self::assertSame([1, 2], $executions[0]->getParameters()->get('itemsInLaunchedJob'));
        // the items of a batch are given as a list, that can be stored and encoded in JSON
        self::assertSame('789', $executions[1]->getId());
        self::assertSame('test.launched_job', $executions[1]->getJobName());
        self::assertSame([3, 4], $executions[1]->getParameters()->get('itemsInLaunchedJob'));
        self::assertStringContainsString('Triggered job for items batch.', $execution->getLogger()->getLogsContent());
    }

    public function testClosureParameter(): void
    {
        $writer = new LaunchJobForItemsBatchWriter(
            $launcher = new BufferingJobLauncher(new SequenceJobExecutionIdGenerator([
                '456',
                '789',
            ]), new SystemClock()),
            'test.launched_job',
            fn(iterable $items) => ['itemsInLaunchedJob' => $items, 'extraParameter' => 'foo'],
        );

        $writer->setJobExecution(
            $execution = JobExecution::createRoot('123', 'test.launch_for_items_writer', new InMemoryJobExecutionLogger(
                new SystemClock()
            ))
        );
        $writer->write([1, 2]);
        $writer->write([3, 4]);

        $executions = $launcher->getExecutions();
        self::assertCount(2, $executions);
        self::assertSame('456', $executions[0]->getId());
        self::assertSame('test.launched_job', $executions[0]->getJobName());
        self::assertSame([1, 2], $executions[0]->getParameters()->get('itemsInLaunchedJob'));
        self::assertSame('foo', $executions[0]->getParameters()->get('extraParameter'));
        self::assertSame('789', $executions[1]->getId());
        self::assertSame('test.launched_job', $executions[1]->getJobName());
        self::assertSame([3, 4], $executions[1]->getParameters()->get('itemsInLaunchedJob'));
        self::assertSame('foo', $executions[1]->getParameters()->get('extraParameter'));
        self::assertStringContainsString('Triggered job for items batch.', $execution->getLogger()->getLogsContent());
    }

    public function testItemsOfABatchGivenAsIsByTheClosureAreStoredAsAList(): void
    {
        $writer = new LaunchJobForItemsBatchWriter(
            $launcher = new BufferingJobLauncher(new SequenceJobExecutionIdGenerator(['456']), new SystemClock()),
            'test.launched_job',
            fn(iterable $items) => ['itemsInLaunchedJob' => $items],
        );
        $writer->setJobExecution(
            JobExecution::createRoot('123', 'test.launch_for_items_writer', new NullJobExecutionLogger())
        );

        $items = new ItemBatch();
        $items->add(250, 3);
        $items->add(250, 4);
        $writer->write($items);

        $serializer = new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock()));
        $stored = $serializer->unserialize($serializer->serialize($launcher->getExecutions()[0]));
        self::assertSame([3, 4], $stored->getParameters()->get('itemsInLaunchedJob'));
    }
}
