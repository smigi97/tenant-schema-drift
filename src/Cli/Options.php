<?php

declare(strict_types=1);

namespace SchemaDrift\Cli;

use InvalidArgumentException;

/** Tiny `--key=value` / `--flag` parser; a framework would be overkill for two commands. */
final class Options
{
    /**
     * @param array<string, string|true> $options
     * @param list<string> $arguments
     */
    private function __construct(private readonly array $options, public readonly array $arguments)
    {
    }

    /** @param list<string> $argv without the script name */
    public static function parse(array $argv): self
    {
        $options = [];
        $arguments = [];
        foreach ($argv as $token) {
            if (str_starts_with($token, '--')) {
                [$key, $value] = array_pad(explode('=', substr($token, 2), 2), 2, true);
                $options[$key] = $value;
            } else {
                $arguments[] = $token;
            }
        }

        return new self($options, $arguments);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->options[$key] ?? $default;

        return $value === true ? '' : $value;
    }

    public function require(string $key): string
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            throw new InvalidArgumentException("Missing required option --{$key}");
        }

        return $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->options);
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->get($key, ''))), 'strlen'));
    }
}
