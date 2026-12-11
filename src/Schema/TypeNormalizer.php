<?php

declare(strict_types=1);

namespace SchemaDrift\Schema;

/**
 * Makes column types from MySQL 5.7 and 8.0 comparable.
 *
 * MySQL 8.0.19+ stopped reporting display widths for integer types: `int(11)` on 5.7
 * is `int` on 8.0, and `tinyint(1)` stays `tinyint(1)`. Tenants that were created on
 * different server versions would otherwise all show as drifted on every int column.
 */
final class TypeNormalizer
{
    public static function normalize(string $columnType): string
    {
        $type = strtolower(trim($columnType));

        // tinyint(1) is the conventional boolean and both versions keep the width.
        if (preg_match('/^tinyint\(1\)(\s+unsigned)?(\s+zerofill)?$/', $type) === 1) {
            return $type;
        }

        // ZEROFILL needs the width to mean anything, so keep it there too.
        if (str_contains($type, 'zerofill')) {
            return preg_replace('/\s+/', ' ', $type) ?? $type;
        }

        $type = preg_replace('/^(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/', '$1', $type) ?? $type;
        $type = preg_replace('/^integer\b/', 'int', $type) ?? $type;

        return preg_replace('/\s+/', ' ', $type) ?? $type;
    }

    /**
     * information_schema.COLUMN_DEFAULT differs too: 8.0 reports CURRENT_TIMESTAMP
     * for some columns where 5.7 reports current_timestamp(), and quoting varies.
     */
    public static function normalizeDefault(?string $default): ?string
    {
        if ($default === null) {
            return null;
        }
        if (preg_match('/^current_timestamp(\(\))?$/i', $default) === 1) {
            return 'CURRENT_TIMESTAMP';
        }

        return $default;
    }

    public static function normalizeExtra(string $extra): string
    {
        // 8.0 adds DEFAULT_GENERATED to columns with expression defaults; 5.7 never does.
        $extra = str_ireplace('DEFAULT_GENERATED', '', $extra);
        $extra = preg_replace('/on update current_timestamp(\(\))?/i', 'on update CURRENT_TIMESTAMP', $extra) ?? $extra;

        return strtolower(trim(preg_replace('/\s+/', ' ', $extra) ?? $extra)) === ''
            ? ''
            : trim(preg_replace('/\s+/', ' ', $extra) ?? $extra);
    }
}
