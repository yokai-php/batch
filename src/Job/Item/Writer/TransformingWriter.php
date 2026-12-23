<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Writer;

use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Job\Item\ElementConfiguratorTrait;
use Yokai\Batch\Job\Item\Exception\SkipItemException;
use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Job\Item\ItemJob;
use Yokai\Batch\Job\Item\ItemProcessorInterface;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\Item\TerminableInterface;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;

/**
 * This {@see ItemWriterInterface} will transform provided items
 * using a {@see ItemProcessorInterface},
 * then will delegate writing to another {@see ItemWriterInterface}.
 */
final class TransformingWriter implements
    ItemWriterInterface,
    JobExecutionAwareInterface,
    InitializableInterface,
    TerminableInterface
{
    use JobExecutionAwareTrait;
    use ElementConfiguratorTrait;

    public function __construct(
        private ItemProcessorInterface $processor,
        private ItemWriterInterface $writer,
    ) {
    }

    /**
     * Each transformed item keeps the key of its item, and a skipped item is reported with this key:
     * in an {@see ItemJob}, it is the index of the item in the reader.
     * Provided with a list, it is the position of the item in the list.
     */
    public function write(iterable $items): void
    {
        $transformedItems = new ItemBatch();

        foreach ($items as $index => $item) {
            if (!\is_string($index) && !\is_int($index)) {
                throw UnexpectedValueException::type('string|int', $index);
            }

            try {
                $transformedItems->add($index, $this->processor->process($item));
            } catch (SkipItemException $exception) {
                $this->jobExecution->getLogger()->debug(
                    \sprintf('Skipping item in writer transformation %s.', $index),
                    $exception->getContext() + ['item' => $exception->getItem()],
                );

                $cause = $exception->getCause();
                if ($cause !== null) {
                    $cause->report($this->jobExecution, $index, $exception->getItem());
                }

                continue;
            }
        }

        if (\count($transformedItems) > 0) {
            $this->writer->write($transformedItems);
        }
    }

    public function initialize(): void
    {
        $this->initializeElements([$this->processor, $this->writer], $this->jobExecution);
    }

    public function terminate(BatchStatus $status): void
    {
        $this->terminateElements([$this->processor, $this->writer], $status, $this->jobExecution);
    }
}
