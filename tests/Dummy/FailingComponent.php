<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Dummy;

use RuntimeException;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemProcessorInterface;
use Yokai\Batch\Job\Item\ItemReaderInterface;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\Item\TerminableInterface;

/**
 * A component that fails to initialize, or to terminate.
 */
final class FailingComponent implements
    ItemReaderInterface,
    ItemProcessorInterface,
    ItemWriterInterface,
    InitializableInterface,
    TerminableInterface
{
    public function __construct(
        private readonly bool $initialize = false,
        private readonly bool $terminate = false,
    ) {
    }

    public function initialize(): void
    {
        if ($this->initialize) {
            throw new RuntimeException('Cannot initialize');
        }
    }

    public function read(): iterable
    {
        return [1, 2, 3];
    }

    public function process(mixed $item): mixed
    {
        return $item;
    }

    public function write(iterable $items): void
    {
    }

    public function terminate(BatchStatus $status): void
    {
        if ($this->terminate) {
            throw new RuntimeException('Cannot terminate with ' . $status->name);
        }
    }
}
