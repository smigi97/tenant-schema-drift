<?php

declare(strict_types=1);

namespace SchemaDrift\Cli;

use Closure;
use InvalidArgumentException;
use JsonException;
use SchemaDrift\Diff\Difference;
use SchemaDrift\Diff\SchemaDiffer;
use SchemaDrift\Reader\SchemaReader;
use SchemaDrift\Schema\Schema;
use Throwable;

final class Application
{
    public const EXIT_OK = 0;
    public const EXIT_DRIFT = 1;
    public const EXIT_ERROR = 2;

    private const USAGE = <<<'TXT'
        Usage:
          schema-drift check    --dsn=DSN --user=USER --tenants=LIKE_PATTERN
                                (--reference=SCHEMA | --reference-file=snapshot.json)
                                [--ignore=table,tmp_*] [--format=text|json]
          schema-drift snapshot --dsn=DSN --user=USER SCHEMA > snapshot.json

        The password is read from the SCHEMA_DRIFT_PASSWORD environment variable so it
        does not end up in shell history or the process list.

        Exit codes: 0 no drift, 1 drift found, 2 error.

        TXT;

    /**
     * @param Closure(string $dsn, string $user, string $password): SchemaReader $readerFactory
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(
        private readonly Closure $readerFactory,
        private $stdout,
        private $stderr,
        private readonly string $password = '',
    ) {
    }

    /** @param list<string> $argv without the script name */
    public function run(array $argv): int
    {
        $command = array_shift($argv);
        $options = Options::parse($argv);

        try {
            return match ($command) {
                'check' => $this->check($options),
                'snapshot' => $this->snapshot($options),
                null, 'help', '--help', '-h' => $this->usage(self::EXIT_OK),
                default => throw new InvalidArgumentException("Unknown command: {$command}"),
            };
        } catch (InvalidArgumentException $e) {
            fwrite($this->stderr, "Error: {$e->getMessage()}\n\n");

            return $this->usage(self::EXIT_ERROR);
        } catch (Throwable $e) {
            fwrite($this->stderr, 'Error: ' . $e->getMessage() . "\n");

            return self::EXIT_ERROR;
        }
    }

    private function check(Options $options): int
    {
        $reader = $this->reader($options);
        $format = $options->get('format', 'text');
        if (!in_array($format, ['text', 'json'], true)) {
            throw new InvalidArgumentException('--format must be text or json');
        }

        $reference = $this->reference($options, $reader);
        $tenants = array_values(array_diff($reader->listSchemas($options->require('tenants')), [$reference->name]));
        if ($tenants === []) {
            throw new InvalidArgumentException('No tenant schemas match --tenants');
        }

        $differ = new SchemaDiffer($options->list('ignore'));
        $report = [];
        foreach ($tenants as $tenant) {
            $report[$tenant] = $differ->diff($reference, $reader->read($tenant));
        }

        $format === 'json' ? $this->printJson($reference, $report) : $this->printText($reference, $report);

        foreach ($report as $differences) {
            if ($differences !== []) {
                return self::EXIT_DRIFT;
            }
        }

        return self::EXIT_OK;
    }

    private function snapshot(Options $options): int
    {
        $schema = $options->arguments[0] ?? throw new InvalidArgumentException('snapshot needs a schema name');
        fwrite($this->stdout, $this->reader($options)->read($schema)->toJson());

        return self::EXIT_OK;
    }

    private function reader(Options $options): SchemaReader
    {
        return ($this->readerFactory)($options->require('dsn'), $options->get('user', 'root') ?? 'root', $this->password);
    }

    private function reference(Options $options, SchemaReader $reader): Schema
    {
        if ($options->has('reference') === $options->has('reference-file')) {
            throw new InvalidArgumentException('Pass exactly one of --reference or --reference-file');
        }
        if ($options->has('reference')) {
            return $reader->read($options->require('reference'));
        }

        $path = $options->require('reference-file');
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException("Cannot read {$path}");
        }
        try {
            return Schema::fromJson($json);
        } catch (JsonException $e) {
            throw new InvalidArgumentException("{$path} is not a valid snapshot: {$e->getMessage()}");
        }
    }

    /** @param array<string, list<Difference>> $report */
    private function printText(Schema $reference, array $report): void
    {
        $drifted = array_filter($report);
        fwrite($this->stdout, sprintf(
            "Compared %d tenant(s) against %s: %d drifted, %d clean.\n",
            count($report),
            $reference->name,
            count($drifted),
            count($report) - count($drifted),
        ));
        foreach ($drifted as $tenant => $differences) {
            fwrite($this->stdout, "\n{$tenant} (" . count($differences) . ")\n");
            foreach ($differences as $difference) {
                fwrite($this->stdout, "  - {$difference->describe()}\n");
            }
        }
    }

    /** @param array<string, list<Difference>> $report */
    private function printJson(Schema $reference, array $report): void
    {
        $tenants = [];
        foreach ($report as $tenant => $differences) {
            $tenants[$tenant] = array_map(static fn (Difference $d) => $d->toArray(), $differences);
        }

        fwrite($this->stdout, json_encode(
            ['reference' => $reference->name, 'tenants' => $tenants],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n");
    }

    private function usage(int $exitCode): int
    {
        fwrite($exitCode === self::EXIT_OK ? $this->stdout : $this->stderr, self::USAGE);

        return $exitCode;
    }
}
