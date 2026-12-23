<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item;

use Throwable;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Job\Item\Exception\SkipItemException;
use Yokai\Batch\Job\JobInterface;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Storage\JobExecutionStorageInterface;

/**
 * This job is at the very center of batch processing.
 * It is built on an ETL (@link https://en.wikipedia.org/wiki/Extract,_transform,_load)
 * architecture, with decoupled and reusable components.
 *
 * Items are Extracted using an {@see ItemReaderInterface}.
 * Then Transformed using an {@see ItemProcessorInterface}.
 * And finally Loaded using an {@see ItemWriterInterface}.
 */
final class ItemJob implements JobInterface
{
    use ElementConfiguratorTrait;

    /**
     * @var list<object>
     */
    private array $elements;

    public function __construct(
        private int $batchSize,
        private ItemReaderInterface $reader,
        private ItemProcessorInterface $processor,
        private ItemWriterInterface $writer,
        private JobExecutionStorageInterface $executionStorage,
    ) {
        $this->elements = [$reader, $processor, $writer];
    }

    final public function execute(JobExecution $jobExecution): void
    {
        $this->initializeElements($this->elements, $jobExecution);

        try {
            $outcome = $this->processItems($jobExecution);
        } catch (Throwable $exception) {
            $this->terminateElements($this->elements, BatchStatus::Failed, $jobExecution);

            throw $exception;
        }

        $this->terminateElements($this->elements, $outcome, $jobExecution);
    }

    /**
     * Read, process and write every item.
     *
     * @return BatchStatus How the item job ended, given to {@see TerminableInterface::terminate()}.
     */
    private function processItems(JobExecution $jobExecution): BatchStatus
    {
        $rootExecution = $jobExecution->getRootExecution();
        $summary = $jobExecution->getSummary();
        $logger = $jobExecution->getLogger();

        $batch = new ItemBatch();
        foreach ($this->reader->read() as $readIndex => $readItem) {
            if (!\is_string($readIndex) && !\is_int($readIndex)) {
                throw UnexpectedValueException::type(
                    'string|int',
                    $readIndex,
                    'The item reader must yield int or string keys, the index of each item',
                );
            }

            $summary->increment('read');

            try {
                $processedItem = $this->processor->process($readItem);
            } catch (SkipItemException $exception) {
                $summary->increment('skipped');
                $logger->debug(
                    \sprintf('Skipping item %s.', $readIndex),
                    $exception->getContext() + ['item' => $exception->getItem()],
                );

                $cause = $exception->getCause();
                if ($cause !== null) {
                    $cause->report($jobExecution, $readIndex, $exception->getItem());
                }

                continue;
            }

            $summary->increment('processed');

            // Every item to write keeps the index of the item read, expanded items included
            foreach ($this->getItemsToWrite($processedItem) as $item) {
                $batch->add($readIndex, $item);

                $writeCount = \count($batch);
                if ($writeCount % $this->batchSize === 0) {
                    // Counted before writing: the writer may change the batch
                    $this->writer->write($batch);
                    $summary->increment('write', $writeCount);
                    $batch = new ItemBatch();

                    $this->executionStorage->store($rootExecution);
                }
            }
        }

        $writeCount = \count($batch);
        if ($writeCount > 0) {
            $this->writer->write($batch);
            $summary->increment('write', $writeCount);

            $this->executionStorage->store($rootExecution);
        }

        return BatchStatus::Completed;
    }

    /**
     * Analyse processed item to determine the items to write.
     *
     * @return iterable<mixed>
     */
    protected function getItemsToWrite(mixed $processedItem): iterable
    {
        if ($processedItem instanceof ExpandProcessedItem) {
            return $processedItem;
        }

        return [$processedItem];
    }
}
