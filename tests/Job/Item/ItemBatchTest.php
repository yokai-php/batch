<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Job\Item\ItemBatch;

final class ItemBatchTest extends TestCase
{
    public function testEmpty(): void
    {
        $batch = new ItemBatch();

        self::assertCount(0, $batch);
        self::assertSame([], self::pairs($batch));
    }

    public function testKeepsEveryItemWithItsIndex(): void
    {
        $batch = new ItemBatch();
        $batch->add(250, 'two hundred fifty');
        $batch->add('12', 'twelve as string');
        $batch->add(12, 'twelve as int');
        $batch->add('john', 'john 1');
        $batch->add('john', 'john 2');

        self::assertCount(5, $batch);
        // repeated indexes are kept, "12" is not converted to an int as an array key would be
        $expected = [
            [250, 'two hundred fifty'],
            ['12', 'twelve as string'],
            [12, 'twelve as int'],
            ['john', 'john 1'],
            ['john', 'john 2'],
        ];
        self::assertSame($expected, self::pairs($batch));
        // it can be iterated again
        self::assertSame($expected, self::pairs($batch));
        self::assertSame(
            ['two hundred fifty', 'twelve as string', 'twelve as int', 'john 1', 'john 2'],
            \iterator_to_array($batch, false),
        );
    }

    public function testJsonEncodedAsTheListOfItems(): void
    {
        $batch = new ItemBatch();
        self::assertSame('[]', \json_encode($batch));

        $batch->add(250, 'a');
        $batch->add('john', ['name' => 'John']);
        $batch->add(250, 'b');
        self::assertSame('["a",{"name":"John"},"b"]', \json_encode($batch));
    }

    /**
     * @return list<array{int|string, mixed}>
     */
    private static function pairs(ItemBatch $batch): array
    {
        $pairs = [];
        foreach ($batch as $index => $item) {
            $pairs[] = [$index, $item];
        }

        return $pairs;
    }
}
