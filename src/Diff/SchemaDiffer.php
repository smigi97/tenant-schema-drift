<?php

declare(strict_types=1);

namespace SchemaDrift\Diff;

use SchemaDrift\Schema\Schema;
use SchemaDrift\Schema\Table;

/**
 * Compares a tenant schema against a reference. Output is sorted so that the same
 * drift always produces the same report (diffable between runs, stable in CI logs).
 *
 * Column order is deliberately not compared: it only matters for SELECT * and
 * positional INSERTs, and reordering a column on a large tenant table is a full
 * table rebuild. Reporting it would bury the drift that actually breaks queries.
 */
final class SchemaDiffer
{
    /** @param list<string> $ignoreTables exact names or shell-style patterns, e.g. "tmp_*" */
    public function __construct(private readonly array $ignoreTables = [])
    {
    }

    /** @return list<Difference> */
    public function diff(Schema $reference, Schema $tenant): array
    {
        $differences = [];
        $names = array_unique([...array_keys($reference->tables), ...array_keys($tenant->tables)]);
        sort($names);

        foreach ($names as $name) {
            if ($this->isIgnored($name)) {
                continue;
            }
            $expected = $reference->tables[$name] ?? null;
            $actual = $tenant->tables[$name] ?? null;

            if ($actual === null) {
                $differences[] = new Difference(DifferenceType::MissingTable, $name);
            } elseif ($expected === null) {
                $differences[] = new Difference(DifferenceType::ExtraTable, $name);
            } else {
                array_push($differences, ...$this->diffColumns($expected, $actual), ...$this->diffIndexes($expected, $actual));
            }
        }

        return $differences;
    }

    /** @return list<Difference> */
    private function diffColumns(Table $expected, Table $actual): array
    {
        $differences = [];
        $names = array_unique([...array_keys($expected->columns), ...array_keys($actual->columns)]);
        sort($names);

        foreach ($names as $name) {
            $want = $expected->columns[$name] ?? null;
            $have = $actual->columns[$name] ?? null;

            if ($have === null) {
                $differences[] = new Difference(DifferenceType::MissingColumn, $expected->name, $name, $want?->describe());
            } elseif ($want === null) {
                $differences[] = new Difference(DifferenceType::ExtraColumn, $expected->name, $name, actual: $have->describe());
            } elseif ($want->describe() !== $have->describe()) {
                $differences[] = new Difference(DifferenceType::ColumnChanged, $expected->name, $name, $want->describe(), $have->describe());
            }
        }

        return $differences;
    }

    /** @return list<Difference> */
    private function diffIndexes(Table $expected, Table $actual): array
    {
        $differences = [];
        $names = array_unique([...array_keys($expected->indexes), ...array_keys($actual->indexes)]);
        sort($names);

        foreach ($names as $name) {
            $want = $expected->indexes[$name] ?? null;
            $have = $actual->indexes[$name] ?? null;

            if ($have === null) {
                $differences[] = new Difference(DifferenceType::MissingIndex, $expected->name, $name, $want?->describe());
            } elseif ($want === null) {
                $differences[] = new Difference(DifferenceType::ExtraIndex, $expected->name, $name, actual: $have->describe());
            } elseif ($want->describe() !== $have->describe()) {
                $differences[] = new Difference(DifferenceType::IndexChanged, $expected->name, $name, $want->describe(), $have->describe());
            }
        }

        return $differences;
    }

    private function isIgnored(string $table): bool
    {
        foreach ($this->ignoreTables as $pattern) {
            if (fnmatch($pattern, $table)) {
                return true;
            }
        }

        return false;
    }
}
