<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

/**
 * One page of a list in the form of generated lists: items, total of all hits, limit and offset.
 *
 * @phpcs:ignore Squiz.Commenting.ClassComment.TagNotAllowed
 * @template T
 */
final readonly class Page
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $limit,
        public int $offset,
    ) {
    }
}
