<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;
use SchemaDrift\Cli\Application;
use SchemaDrift\Schema\Column;
use SchemaDrift\Schema\Schema;
use SchemaDrift\Schema\Table;

final class ApplicationTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;
    private InMemoryReader $reader;
    /** @var list<array{string, string, string}> */
    private array $connections = [];

    protected function setUp(): void
    {
        $this->out = fopen('php://memory', 'w+');
        $this->err = fopen('php://memory', 'w+');

        $users = static fn (array $extra = []) => ['users' => new Table('users', [
            'id' => new Column('id', 'int unsigned', false, null, 'auto_increment'),
            ...$extra,
        ], [])];

        $this->reader = new InMemoryReader([
            'tenant_template' => new Schema('tenant_template', $users(['email' => new Column('email', 'varchar(191)', false, null)])),
            'tenant_acme' => new Schema('tenant_acme', $users(['email' => new Column('email', 'varchar(191)', false, null)])),
            'tenant_globex' => new Schema('tenant_globex', $users()),
            'other_db' => new Schema('other_db', []),
        ]);
    }

    private function runCli(string ...$argv): int
    {
        $app = new Application(function (string $dsn, string $user, string $password) {
            $this->connections[] = [$dsn, $user, $password];

            return $this->reader;
        }, $this->out, $this->err, 'secret');

        return $app->run($argv);
    }

    private function stdout(): string
    {
        rewind($this->out);

        return (string) stream_get_contents($this->out);
    }

    private function errors(): string
    {
        rewind($this->err);

        return (string) stream_get_contents($this->err);
    }

    public function testCheckReportsDriftAndExitsWithOne(): void
    {
        $code = $this->runCli('check', '--dsn=mysql:host=db', '--user=ro', '--reference=tenant_template', '--tenants=tenant\_%');

        self::assertSame(Application::EXIT_DRIFT, $code);
        self::assertStringContainsString('Compared 2 tenant(s) against tenant_template: 1 drifted, 1 clean.', $this->stdout());
        self::assertStringContainsString('missing column users.email (varchar(191) NOT NULL)', $this->stdout());
        self::assertStringNotContainsString('tenant_acme (', $this->stdout());
        self::assertSame([['mysql:host=db', 'ro', 'secret']], $this->connections);
    }

    public function testReferenceIsNotComparedWithItself(): void
    {
        $this->runCli('check', '--dsn=x', '--reference=tenant_template', '--tenants=tenant\_%', '--format=json');

        $report = json_decode($this->stdout(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['tenant_acme', 'tenant_globex'], array_keys($report['tenants']));
        self::assertSame('missing_column', $report['tenants']['tenant_globex'][0]['type']);
    }

    public function testCleanRunExitsWithZero(): void
    {
        $code = $this->runCli('check', '--dsn=x', '--reference=tenant_template', '--tenants=tenant\_acme');

        self::assertSame(Application::EXIT_OK, $code);
    }

    public function testSnapshotCanBeUsedAsReference(): void
    {
        self::assertSame(0, $this->runCli('snapshot', '--dsn=x', 'tenant_template'));
        $file = tempnam(sys_get_temp_dir(), 'snap');
        file_put_contents($file, $this->stdout());
        ftruncate($this->out, 0);

        $code = $this->runCli('check', '--dsn=x', "--reference-file={$file}", '--tenants=tenant\_%');
        unlink($file);

        self::assertSame(Application::EXIT_DRIFT, $code);
        self::assertStringContainsString('1 drifted', $this->stdout());
    }

    public function testUsageErrorsExitWithTwo(): void
    {
        self::assertSame(Application::EXIT_ERROR, $this->runCli('check', '--dsn=x', '--tenants=tenant\_%'));
        self::assertStringContainsString('exactly one of --reference or --reference-file', $this->errors());

        self::assertSame(Application::EXIT_ERROR, $this->runCli('nope'));
        self::assertSame(Application::EXIT_ERROR, $this->runCli('check', '--dsn=x', '--reference=tenant_template', '--tenants=none\_%'));
    }

    public function testHelp(): void
    {
        self::assertSame(Application::EXIT_OK, $this->runCli('--help'));
        self::assertStringContainsString('Usage:', $this->stdout());
    }
}
