# Genie Tree

A framework-independent PHP library for building and traversing hierarchical trees from flat arrays or objects.

## Requirements

- PHP 8.2 or later

## Installation

```bash
composer require genie/tree
```

## Basic usage

```php
use Genie\Tree\Tree;

$tree = new Tree([
    ['id' => 1, 'parent_id' => null, 'name' => 'Root'],
    ['id' => 2, 'parent_id' => 1, 'name' => 'Child'],
]);

$nested = $tree->fetchNested();
$flat = $tree->fetchFlat();
$node = $tree->find(2);
$ancestors = $tree->fetchAncestors(2);
```

Custom key names are supported:

```php
$tree = new Tree($items, primaryKey: 'key', parentKey: 'parent');
```

## Data and validation rules

- Items must be arrays or objects.
- Every item must have a unique integer or string primary key.
- A `null` parent key identifies a root item.
- Every non-null parent key must refer to an item in the same input.
- Cycles and duplicate IDs are rejected with `InvalidArgumentException`.
- The input order is preserved among siblings.
- Integer and string identifiers are distinct (`1` and `'1'` are different IDs).

## API

- `fetchFlat()` returns a depth-first list of `['item' => ..., 'depth' => ...]` entries.
- `fetchNested()` returns a root `TreeNode` whose children are root-level items.
- `find($id)` returns a matching `TreeNode` or `null`.
- `fetchAncestors($id)` returns ancestor items from root to immediate parent.
- `getPathsKeys($ids)` returns unique IDs along the requested paths, in first-seen order.
- `filter($callback)` retains matching nodes and the ancestors needed to preserve their hierarchy.
- `TreeNode` supports `each`, `map`, `filter`, `reduce`, `toArray` and JSON serialization.
- `Tree` is iterable in depth-first order.

This package is framework-independent and has no Laravel or database dependency. Laravel/Eloquent integration can be provided by a separate adapter package.

## Development

```bash
composer install
composer test
```

## License

To be selected before the first public release.
