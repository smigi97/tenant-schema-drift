<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Unit\Cli;

use RuntimeException;
use SchemaDrift\Reader\SchemaReader;
use SchemaDrift\Schema\Schema;

final class InMemoryReader implements SchemaReader
{
    /** @param array<string, Schema> $schemas */
    public function __construct(private readonly array $schemas)
    {
    }

    public function listSchemas(string $likePattern): array
    {
        // Same semantics as SQL LIKE: % = any run, _ = one char, backslash escapes.
        $regex = '';
        for ($i = 0, $n = strlen($likePattern); $i < $n; $i++) {
            $char = $likePattern[$i];
            $regex .= match (true) {
                $char === '\\' && $i + 1 < $n => preg_quote($likePattern[++$i], '/'),
                $char === '%' => '.*',
                $char === '_' => '.',
                default => preg_quote($char, '/'),
            };
        }
        $regex = "/^{$regex}$/";
        $names = array_values(array_filter(array_keys($this->schemas), static fn ($n) => preg_match($regex, $n) === 1));
        sort($names);

        return $names;
    }

    public function read(string $schemaName): Schema
    {
        return $this->schemas[$schemaName] ?? throw new RuntimeException("Unknown schema {$schemaName}");
    }
}
