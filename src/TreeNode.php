<?php

declare(strict_types=1);

namespace Genie\Tree;

use Closure;
use JsonSerializable;

final class TreeNode implements JsonSerializable
{
    /** @var list<TreeNode> */
    private array $children = [];

    /** @param list<mixed> $ancestors */
    public function __construct(
        public mixed $item = null,
        public int $depth = 0,
        public ?self $parent = null,
        private array $ancestors = [],
    ) {
    }

    /** @return list<TreeNode> */
    public function children(): array
    {
        return $this->children;
    }

    /** @return list<mixed> */
    public function ancestors(): array
    {
        return $this->ancestors;
    }

    /** @param list<TreeNode> $children */
    public function addChildren(array $children): self
    {
        $this->children = $children;
        foreach ($this->children as $child) {
            $child->parent = $this;
        }

        return $this;
    }

    /** @param list<mixed> $ancestors */
    public function addAncestors(array $ancestors): self
    {
        $this->ancestors = $ancestors;

        return $this;
    }

    public function each(callable $callback): void
    {
        $callback($this->item, $this->depth);

        foreach ($this->children as $child) {
            $child->each($callback);
        }
    }

    public function map(callable $callback): self
    {
        $mapped = new self(
            $callback($this->item, $this->depth),
            $this->depth,
            $this->parent,
            $this->ancestors,
        );

        $children = [];
        foreach ($this->children as $child) {
            $children[] = $child->map($callback);
        }

        return $mapped->addChildren($children);
    }

    /**
     * Keeps matching nodes and the ancestors needed to preserve their hierarchy.
     * A non-matching node is retained when it has matching descendants.
     */
    public function filter(callable $callback): ?self
    {
        $children = [];
        foreach ($this->children as $child) {
            $filtered = $child->filter($callback);
            if ($filtered !== null) {
                $children[] = $filtered;
            }
        }

        if (!$callback($this->item, $this->depth) && $children === []) {
            return null;
        }

        return (new self($this->item, $this->depth, $this->parent, $this->ancestors))
            ->addChildren($children);
    }

    public function reduce(callable $callback, mixed $initial): mixed
    {
        $result = $callback($initial, $this->item, $this->depth);

        foreach ($this->children as $child) {
            $result = $child->reduce($callback, $result);
        }

        return $result;
    }

    /** @return array{item: mixed, depth: int, children: list<array>, ancestors: list<mixed>} */
    public function toArray(): array
    {
        $children = array_map(static fn (self $child): array => $child->toArray(), $this->children);

        return [
            'item' => self::normalizeItem($this->item),
            'depth' => $this->depth,
            'children' => $children,
            'ancestors' => array_map(self::normalizeItem(...), $this->ancestors),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __get(string $name): mixed
    {
        if (is_array($this->item)) {
            return $this->item[$name] ?? null;
        }

        return is_object($this->item) ? ($this->item->{$name} ?? null) : null;
    }

    public function __call(string $name, array $arguments): mixed
    {
        if (is_object($this->item) && is_callable([$this->item, $name])) {
            return $this->item->{$name}(...$arguments);
        }

        throw new \BadMethodCallException(sprintf('Method "%s" is not available on the tree item.', $name));
    }

    private static function normalizeItem(mixed $item): mixed
    {
        if ($item instanceof JsonSerializable) {
            return $item->jsonSerialize();
        }

        if (is_object($item) && method_exists($item, 'toArray')) {
            return $item->toArray();
        }

        return $item;
    }
}
