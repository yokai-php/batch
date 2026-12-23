<?php

declare(strict_types=1);

namespace Yokai\Batch\Test\Job\Item\Writer;

use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemJob;
use Yokai\Batch\Job\Item\ItemWriterInterface;

/**
 * This {@see ItemWriterInterface} should be used in test
 * for components working with generic {@see ItemWriterInterface}.
 * It provides convenient methods retrieve written items along execution
 * and perform assertions on these.
 */
final class InMemoryWriter implements ItemWriterInterface, InitializableInterface
{
    /**
     * @var list<mixed>
     */
    private array $items = [];

    /**
     * @var list<list<mixed>>
     */
    private array $batchItems = [];

    /**
     * @var list<list<mixed>>
     */
    private array $batchIndexes = [];

    public function initialize(): void
    {
        $this->items = [];
    }

    public function write(iterable $items): void
    {
        $batch = [];
        $indexes = [];
        foreach ($items as $index => $item) {
            $this->items[] = $item;
            $batch[] = $item;
            $indexes[] = $index;
        }
        $this->batchItems[] = $batch;
        $this->batchIndexes[] = $indexes;
    }

    /**
     * @return list<mixed>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @return list<list<mixed>>
     */
    public function getBatchItems(): array
    {
        return $this->batchItems;
    }

    /**
     * The keys of the items of each batch, in the same order as {@see InMemoryWriter::getBatchItems()}.
     * In an {@see ItemJob}, it is the index each item had in the reader.
     *
     * @return list<list<mixed>>
     */
    public function getBatchIndexes(): array
    {
        return $this->batchIndexes;
    }
}
