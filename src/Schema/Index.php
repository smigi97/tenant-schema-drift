<?php

declare(strict_types=1);

namespace SchemaDrift\Schema;

final readonly class Index
{
    /** @param list<string> $columns in index order */
    public function __construct(
        public string $name,
        public array $columns,
        public bool $unique,
    ) {
    }

    public function describe(): string
    {
        return ($this->unique ? 'UNIQUE ' : '') . '(' . implode(', ', $this->columns) . ')';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['columns' => $this->columns, 'unique' => $this->unique];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $name, array $data): self
    {
        return new self($name, array_values(array_map('strval', $data['columns'])), (bool) $data['unique']);
    }
}
