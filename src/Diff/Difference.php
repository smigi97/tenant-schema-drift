<?php

declare(strict_types=1);

namespace SchemaDrift\Diff;

final readonly class Difference
{
    public function __construct(
        public DifferenceType $type,
        public string $table,
        public ?string $object = null,
        public ?string $expected = null,
        public ?string $actual = null,
    ) {
    }

    public function describe(): string
    {
        $target = $this->object === null ? $this->table : "{$this->table}.{$this->object}";

        return match ($this->type) {
            DifferenceType::MissingTable, DifferenceType::MissingColumn, DifferenceType::MissingIndex
                => "{$this->type->label()} {$target}" . ($this->expected !== null ? " ({$this->expected})" : ''),
            DifferenceType::ExtraTable, DifferenceType::ExtraColumn, DifferenceType::ExtraIndex
                => "{$this->type->label()} {$target}" . ($this->actual !== null ? " ({$this->actual})" : ''),
            DifferenceType::ColumnChanged, DifferenceType::IndexChanged
                => "{$this->type->label()} {$target}: expected {$this->expected}, found {$this->actual}",
        };
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'table' => $this->table,
            'object' => $this->object,
            'expected' => $this->expected,
            'actual' => $this->actual,
        ];
    }
}
