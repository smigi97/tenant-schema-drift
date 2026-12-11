<?php

declare(strict_types=1);

namespace SchemaDrift\Schema;

final readonly class Column
{
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable,
        public ?string $default,
        public string $extra = '',
    ) {
    }

    public function describe(): string
    {
        $parts = [$this->type, $this->nullable ? 'NULL' : 'NOT NULL'];
        if ($this->default !== null) {
            $parts[] = "DEFAULT {$this->default}";
        }
        if ($this->extra !== '') {
            $parts[] = $this->extra;
        }

        return implode(' ', $parts);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['type' => $this->type, 'nullable' => $this->nullable, 'default' => $this->default, 'extra' => $this->extra];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $name, array $data): self
    {
        return new self($name, (string) $data['type'], (bool) $data['nullable'], $data['default'] ?? null, (string) ($data['extra'] ?? ''));
    }
}
