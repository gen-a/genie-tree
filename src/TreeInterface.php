<?php

declare(strict_types=1);

namespace Genie\Tree;

interface TreeInterface extends \IteratorAggregate
{
    /** @return list<array{item: mixed, depth: int}> */
    public function fetchFlat(): array;

    public function fetchNested(): TreeNode;

    /** @return list<mixed> Root-to-parent items; excludes the requested item. */
    public function fetchAncestors(int|string $id): array;

    public function find(int|string $id): ?TreeNode;

    /** @param iterable<int|string> $ids @return list<int|string> */
    public function getPathsKeys(iterable $ids): array;
}
