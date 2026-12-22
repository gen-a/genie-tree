<?php

declare(strict_types=1);

namespace Genie\Tree;

use ArrayIterator;
use InvalidArgumentException;
use Traversable;

/**
 * Builds an in-memory tree from a flat iterable of arrays or objects.
 * IDs must be unique and every non-root parent must exist in the input.
 */
final class Tree implements TreeInterface
{
    /** @var array<string, mixed> */
    private array $items = [];

    /** @var array<string, list<string>> */
    private array $children = [];

    /** @var array<string, list<string>> */
    private array $paths = [];

    /** @var list<string> */
    private array $orderedIds = [];

    /** @var array<string, int|string> */
    private array $originalIds = [];

    /** @param iterable<mixed> $items */
    public function __construct(
        iterable $items,
        private readonly string $primaryKey = 'id',
        private readonly string $parentKey = 'parent_id',
    ) {
        $parentKeys = [];
        foreach ($items as $item) {
            $id = $this->read($item, $this->primaryKey);
            $parentId = $this->read($item, $this->parentKey);

            if (!is_int($id) && !is_string($id)) {
                throw new InvalidArgumentException(sprintf('Tree item key "%s" must be an integer or string.', $this->primaryKey));
            }

            $key = $this->key($id);
            if (array_key_exists($key, $this->items)) {
                throw new InvalidArgumentException(sprintf('Duplicate tree item ID "%s".', (string) $id));
            }

            if ($parentId !== null && !is_int($parentId) && !is_string($parentId)) {
                throw new InvalidArgumentException(sprintf('Parent key "%s" must be an integer, string, or null.', $this->parentKey));
            }

            $this->items[$key] = $item;
            $this->originalIds[$key] = $id;
            $this->children[$key] = [];
            $parentKeys[$key] = $parentId;
        }

        $this->children[''] = [];
        foreach ($parentKeys as $key => $parentId) {
            $this->children[$this->key($parentId)][] = $key;
        }

        $this->validateAndIndex();
    }

    public static function create(iterable $items, string $primaryKey = 'id', string $parentKey = 'parent_id'): self
    {
        return new self($items, $primaryKey, $parentKey);
    }

    /** @return Traversable<int, mixed> */
    public function getIterator(): Traversable
    {
        foreach ($this->orderedIds as $key) {
            yield $this->items[$key];
        }
    }

    /** @return list<array{item: mixed, depth: int}> */
    public function fetchFlat(): array
    {
        $result = [];
        foreach ($this->orderedIds as $key) {
            $result[] = ['item' => $this->items[$key], 'depth' => count($this->paths[$key])];
        }

        return $result;
    }

    public function fetchNested(): TreeNode
    {
        $root = new TreeNode();
        $nodes = [];
        foreach ($this->items as $key => $item) {
            $nodes[$key] = new TreeNode($item, count($this->paths[$key] ?? []));
        }

        foreach ($this->children as $parentKey => $childKeys) {
            if ($parentKey === '') {
                $root->addChildren(array_map(static fn (string $key): TreeNode => $nodes[$key], $childKeys));
                continue;
            }

            $parent = $nodes[$parentKey];
            $parent->addChildren(array_map(static fn (string $key): TreeNode => $nodes[$key], $childKeys));
        }

        foreach ($nodes as $key => $node) {
            $parentKey = $this->parentKeyOf($this->items[$key]);
            $node->addAncestors($this->fetchAncestors($this->originalIds[$key]));
            if ($parentKey !== null) {
                $node->parent = $nodes[$this->key($parentKey)];
            }
        }

        return $root;
    }

    /** @return list<mixed> */
    public function fetchAncestors(int|string $id): array
    {
        $key = $this->key($id);
        if (!isset($this->paths[$key])) {
            return [];
        }

        $ancestors = [];
        foreach (array_slice($this->paths[$key], 0, -1) as $ancestorKey) {
            $ancestors[] = $this->items[$ancestorKey];
        }

        return $ancestors;
    }

    public function find(int|string $id): ?TreeNode
    {
        $key = $this->key($id);
        if (!array_key_exists($key, $this->items)) {
            return null;
        }

        $root = $this->fetchNested();
        $stack = $root->children();
        while ($stack !== []) {
            $node = array_pop($stack);
            if ($this->key($this->read($node->item, $this->primaryKey)) === $key) {
                return $node;
            }
            foreach ($node->children() as $child) {
                $stack[] = $child;
            }
        }

        return null;
    }

    /** @param iterable<int|string> $ids @return list<int|string> */
    public function getPathsKeys(iterable $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            foreach ($this->paths[$this->key($id)] ?? [] as $key) {
                $result[$key] = $this->originalIds[$key];
            }
        }

        return array_values($result);
    }

    public function filter(callable $callback): TreeNode
    {
        $root = $this->fetchNested();
        $children = [];
        foreach ($root->children() as $child) {
            $filtered = $child->filter($callback);
            if ($filtered !== null) {
                $children[] = $filtered;
            }
        }

        return $root->addChildren($children);
    }

    private function validateAndIndex(): void
    {
        foreach ($this->items as $key => $item) {
            $parentId = $this->parentKeyOf($item);
            if ($parentId !== null && !array_key_exists($this->key($parentId), $this->items)) {
                throw new InvalidArgumentException(sprintf('Parent "%s" for tree item "%s" does not exist.', (string) $parentId, (string) $this->originalIds[$key]));
            }
        }

        $visiting = [];
        $visited = [];
        foreach (array_keys($this->items) as $key) {
            $this->visit($key, [], $visiting, $visited);
        }

        foreach ($this->children[''] ?? [] as $rootKey) {
            $this->indexDepthFirst($rootKey, []);
        }

        if (count($this->orderedIds) !== count($this->items)) {
            throw new InvalidArgumentException('The supplied items contain a cycle and cannot form a tree.');
        }
    }

    /** @param array<string, true> $visiting @param array<string, true> $visited @param list<string> $trail */
    private function visit(string $key, array $trail, array &$visiting, array &$visited): void
    {
        if (isset($visiting[$key])) {
            throw new InvalidArgumentException('The supplied items contain a parent cycle.');
        }
        if (isset($visited[$key])) {
            return;
        }

        $visiting[$key] = true;
        $parentId = $this->parentKeyOf($this->items[$key]);
        if ($parentId !== null) {
            $this->visit($this->key($parentId), [...$trail, $key], $visiting, $visited);
        }
        unset($visiting[$key]);
        $visited[$key] = true;
    }

    /** @param list<string> $parentPath */
    private function indexDepthFirst(string $key, array $parentPath): void
    {
        $path = [...$parentPath, $key];
        $this->paths[$key] = $path;
        $this->orderedIds[] = $key;

        foreach ($this->children[$key] ?? [] as $childKey) {
            $this->indexDepthFirst($childKey, $path);
        }
    }

    private function parentKeyOf(mixed $item): int|string|null
    {
        $value = $this->read($item, $this->parentKey);
        return $value === null ? null : $value;
    }

    private function read(mixed $item, string $key): mixed
    {
        if (is_array($item)) {
            return $item[$key] ?? null;
        }
        if (is_object($item)) {
            return $item->{$key} ?? null;
        }

        throw new InvalidArgumentException('Tree items must be arrays or objects.');
    }

    private function key(int|string|null $id): string
    {
        return $id === null ? '' : get_debug_type($id).':'.(string) $id;
    }
}
