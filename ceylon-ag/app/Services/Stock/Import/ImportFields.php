<?php

namespace App\Services\Stock\Import;

/**
 * The template columns (one row = one item), and the header names that are recognised for each one
 * when a file's columns are mapped automatically.
 */
final class ImportFields
{
    /** field => [label, required, synonyms] */
    public const FIELDS = [
        'product_name' => ['Product Name', false, ['product', 'product name', 'item', 'item name', 'name']],
        'sku' => ['Product SKU', false, ['sku', 'product sku', 'item code', 'code', 'product code']],
        'variant' => ['Product Variant', false, ['variant', 'product variant', 'size', 'variation']],
        'batch_number' => ['Batch Number', false, ['batch number', 'batch', 'batch no', 'lot', 'lot number']],
        'reference_number' => ['Reference Number', false, ['reference number', 'reference', 'ref', 'ref no', 'invoice', 'invoice number', 'grn']],
        'received_date' => ['Received Date', false, ['received date', 'date received', 'received', 'date', 'grn date']],
        'notes' => ['Notes', false, ['notes', 'note', 'remarks', 'comment', 'comments']],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::FIELDS);
    }

    /** @return list<string> template header row */
    public static function labels(): array
    {
        return array_column(self::FIELDS, 0);
    }

    public static function label(string $field): string
    {
        return self::FIELDS[$field][0] ?? $field;
    }

    /**
     * Match file headers to fields: exact synonym first, ignoring case, spaces, "_" and "-".
     *
     * @param  list<string>  $headers
     * @return array<string, string|null> field => header
     */
    public static function autoMap(array $headers): array
    {
        $normalised = [];
        foreach ($headers as $header) {
            $normalised[self::normalise($header)] ??= $header;
        }

        $map = [];
        $used = [];
        foreach (self::FIELDS as $field => [$label, , $synonyms]) {
            $map[$field] = null;
            foreach ([self::normalise($label), ...array_map([self::class, 'normalise'], $synonyms)] as $candidate) {
                if (isset($normalised[$candidate]) && ! isset($used[$candidate])) {
                    $map[$field] = $normalised[$candidate];
                    $used[$candidate] = true;
                    break;
                }
            }
        }

        return $map;
    }

    /** @return list<string> problems with a mapping (empty when usable) */
    public static function mappingProblems(array $map): array
    {
        $problems = [];

        if (empty($map['product_name']) && empty($map['sku'])) {
            $problems[] = 'Map a column to Product Name or Product SKU.';
        }

        foreach (self::FIELDS as $field => [$label, $required]) {
            if ($required && empty($map[$field])) {
                $problems[] = "Map a column to {$label}.";
            }
        }

        $chosen = array_filter($map);
        if (count($chosen) !== count(array_unique($chosen))) {
            $problems[] = 'Each file column can only be used once.';
        }

        return $problems;
    }

    public static function normalise(string $header): string
    {
        return trim(preg_replace('/[\s_\-]+/', ' ', mb_strtolower(trim($header, " \t\n\r\0\x0B\u{FEFF}"))));
    }
}
