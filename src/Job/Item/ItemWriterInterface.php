<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item;

/**
 * The item writer is responsible for writing transformed items in {@see ItemJob}.
 */
interface ItemWriterInterface
{
    /**
     * Writes items.
     *
     * In an {@see ItemJob}, the key of each item is the index it had in the reader.
     * Keys are not positions in the batch, and an index may appear several times:
     * use iterator_to_array($items, false) to get a list, never iterator_to_array($items) that would lose items.
     * Other callers may provide any iterable, a list for instance.
     *
     * @param iterable<mixed> $items A batch of items to write
     */
    public function write(iterable $items): void;
}
