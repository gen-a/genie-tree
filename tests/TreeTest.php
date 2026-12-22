<?php

declare(strict_types=1);

namespace Genie\Tree\Tests;

use Genie\Tree\Tree;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TreeTest extends TestCase
{
    /** @return list<array{id: int, parent_id: int|null, name: string}> */
    private function items(): array
    {
        return [
            ['id' => 1, 'parent_id' => null, 'name' => 'Root'],
            ['id' => 2, 'parent_id' => 1, 'name' => 'Child A'],
            ['id' => 3, 'parent_id' => 1, 'name' => 'Child B'],
            ['id' => 4, 'parent_id' => 2, 'name' => 'Grandchild'],
        ];
    }

    public function test_builds_flat_tree_in_depth_first_order(): void
    {
        $flat = (new Tree($this->items()))->fetchFlat();

        self::assertSame([1, 2, 4, 3], array_column(array_column($flat, 'item'), 'id'));
        self::assertSame([1, 2, 3, 2], array_column($flat, 'depth'));
    }

    public function test_builds_nested_tree_and_parent_links(): void
    {
        $root = (new Tree($this->items()))->fetchNested();

        self::assertCount(1, $root->children());
        self::assertSame('Root', $root->children()[0]->name);
        self::assertSame(2, $root->children()[0]->children()[0]->item['id']);
        self::assertSame($root->children()[0], $root->children()[0]->children()[0]->parent);
    }

    public function test_finds_item_and_returns_null_for_unknown_id(): void
    {
        $tree = new Tree($this->items());

        self::assertSame('Child A', $tree->find(2)?->name);
        self::assertNull($tree->find(999));
    }

    public function test_returns_ancestors_from_root_to_parent(): void
    {
        $ancestors = (new Tree($this->items()))->fetchAncestors(4);

        self::assertSame([1, 2], array_column($ancestors, 'id'));
    }

    public function test_returns_unique_path_keys(): void
    {
        self::assertSame([1, 2, 4, 3], (new Tree($this->items()))->getPathsKeys([4, 3]));
    }

    public function test_filter_keeps_ancestors_of_matching_descendants(): void
    {
        $filtered = (new Tree($this->items()))->filter(
            static fn (array $item): bool => $item['id'] === 4,
        );

        self::assertSame([1], array_column(array_map(static fn ($node) => $node->item, $filtered->children()), 'id'));
        self::assertSame(2, $filtered->children()[0]->children()[0]->item['id']);
        self::assertSame(4, $filtered->children()[0]->children()[0]->children()[0]->item['id']);
    }

    public function test_maps_all_nodes(): void
    {
        $mapped = (new Tree($this->items()))->fetchNested()->map(
            static fn (?array $item): ?string => $item['name'] ?? null,
        );

        self::assertSame('Root', $mapped->children()[0]->item);
        self::assertSame('Grandchild', $mapped->children()[0]->children()[0]->children()[0]->item);
    }

    public function test_iterates_items_in_depth_first_order(): void
    {
        self::assertSame([1, 2, 4, 3], array_map(
            static fn (array $item): int => $item['id'],
            iterator_to_array(new Tree($this->items()), false),
        ));
    }

    public function test_supports_zero_as_a_valid_id(): void
    {
        $tree = new Tree([
            ['id' => 0, 'parent_id' => null],
            ['id' => 1, 'parent_id' => 0],
        ]);

        self::assertSame(1, $tree->find(1)?->item['id']);
        self::assertSame([0], array_column($tree->fetchAncestors(1), 'id'));
    }

    public function test_rejects_duplicate_ids(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Tree([
            ['id' => 1, 'parent_id' => null],
            ['id' => 1, 'parent_id' => null],
        ]);
    }

    public function test_rejects_missing_parent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Tree([['id' => 1, 'parent_id' => 99]]);
    }

    public function test_rejects_parent_cycles(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Tree([
            ['id' => 1, 'parent_id' => 2],
            ['id' => 2, 'parent_id' => 1],
        ]);
    }
}
