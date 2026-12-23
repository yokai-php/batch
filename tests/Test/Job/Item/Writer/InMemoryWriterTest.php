<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Test\Job\Item\Writer;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Job\Item\ItemBatch;
use Yokai\Batch\Test\Job\Item\Writer\InMemoryWriter;

final class InMemoryWriterTest extends TestCase
{
    public function test(): void
    {
        $writer = new InMemoryWriter();
        self::assertSame([], $writer->getItems());
        $writer->initialize();
        self::assertSame([], $writer->getItems());
        $writer->write([1, 2, 3]);
        self::assertSame([1, 2, 3], $writer->getItems());
        $writer->write([4, 5, 6]);
        self::assertSame([1, 2, 3, 4, 5, 6], $writer->getItems());
        $writer->initialize();
        $writer->write([7, 8, 9]);
        self::assertSame([7, 8, 9], $writer->getItems());
    }

    public function testBatches(): void
    {
        $writer = new InMemoryWriter();
        self::assertSame([], $writer->getBatchItems());
        self::assertSame([], $writer->getBatchIndexes());

        $writer->write(['a', 'b']);
        $batch = new ItemBatch();
        $batch->add(250, 'c');
        $batch->add('d', 'd');
        $batch->add(250, 'e');
        $writer->write($batch);

        self::assertSame([['a', 'b'], ['c', 'd', 'e']], $writer->getBatchItems());
        self::assertSame([[0, 1], [250, 'd', 250]], $writer->getBatchIndexes());
    }
}
