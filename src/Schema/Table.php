<?php

declare(strict_types=1);

namespace SchemaDrift\Schema;

final readonly class Table
{
    /**
     * @param array<string, Column> $columns keyed by name
     * @param array<string, Index> $indexes keyed by name
     */
    public function __construct(
        public string $name,
        public array $columns,
        public array $indexes,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'columns' => array_map(static fn (Column $c) => $c->toArray(), $this->columns),
            'indexes' => array_map(static fn (Index $i) => $i->toArray(), $this->indexes),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $name, array $data): self
    {
        $columns = [];
        foreach ($data['columns'] ?? [] as $columnName => $column) {
            $columns[(string) $columnName] = Column::fromArray((string) $columnName, $column);
        }
        $indexes = [];
        foreach ($data['indexes'] ?? [] as $indexName => $index) {
            $indexes[(string) $indexName] = Index::fromArray((string) $indexName, $index);
        }

        return new self($name, $columns, $indexes);
    }
}
