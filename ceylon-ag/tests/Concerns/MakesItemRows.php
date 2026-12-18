<?php

namespace Tests\Concerns;

/** Upload rows for tests: one row is one item. */
trait MakesItemRows
{
    /** @return list<array<string, string>> $count identical rows of $product */
    protected function itemRows(string $product, int $count, array $fields = []): array
    {
        return array_fill(0, $count, ['product_name' => $product, ...$fields]);
    }
}
