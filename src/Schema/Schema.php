<?php

declare(strict_types=1);

namespace SchemaDrift\Schema;

use JsonException;

final readonly class Schema
{
    /** @param array<string, Table> $tables keyed by name */
    public function __construct(
        public string $name,
        public array $tables,
    ) {
    }

    public function toJson(): string
    {
        $tables = array_map(static fn (Table $t) => $t->toArray(), $this->tables);
        ksort($tables);

        return json_encode(['schema' => $this->name, 'tables' => $tables], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /** @throws JsonException */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $tables = [];
        foreach ($data['tables'] ?? [] as $name => $table) {
            $tables[(string) $name] = Table::fromArray((string) $name, $table);
        }

        return new self((string) ($data['schema'] ?? 'snapshot'), $tables);
    }
}
