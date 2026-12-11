<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use SchemaDrift\Diff\SchemaDiffer;
use SchemaDrift\Reader\MysqlSchemaReader;

/**
 * Runs against a real MySQL server. Set SCHEMA_DRIFT_TEST_DSN, _USER and _PASSWORD
 * (CI does this with a MySQL service container); skipped otherwise.
 */
final class MysqlSchemaReaderTest extends TestCase
{
    private const SCHEMAS = ['drifttest_ref', 'drifttest_same', 'drifttest_drifted'];

    private PDO $pdo;
    private MysqlSchemaReader $reader;

    protected function setUp(): void
    {
        $dsn = getenv('SCHEMA_DRIFT_TEST_DSN');
        if ($dsn === false || $dsn === '') {
            self::markTestSkipped('SCHEMA_DRIFT_TEST_DSN not set');
        }

        $this->pdo = new PDO($dsn, getenv('SCHEMA_DRIFT_TEST_USER') ?: 'root', getenv('SCHEMA_DRIFT_TEST_PASSWORD') ?: '');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->reader = new MysqlSchemaReader($this->pdo);

        foreach (self::SCHEMAS as $schema) {
            $this->pdo->exec("DROP DATABASE IF EXISTS `{$schema}`");
            $this->pdo->exec("CREATE DATABASE `{$schema}`");
        }

        $orders = <<<'SQL'
            CREATE TABLE `%s`.orders (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'new',
                is_paid TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_customer_status (customer_id, status)
            )
            SQL;
        $this->pdo->exec(sprintf($orders, 'drifttest_ref'));
        $this->pdo->exec(sprintf($orders, 'drifttest_same'));

        // The drifted tenant missed one migration and got a hand-made hotfix.
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE drifttest_drifted.orders (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'new',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_customer_status (customer_id, status),
                KEY hotfix_created (created_at)
            )
            SQL);
        $this->pdo->exec('CREATE VIEW drifttest_drifted.recent_orders AS SELECT id FROM drifttest_drifted.orders');
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            foreach (self::SCHEMAS as $schema) {
                $this->pdo->exec("DROP DATABASE IF EXISTS `{$schema}`");
            }
        }
    }

    public function testListsSchemasByPattern(): void
    {
        self::assertSame(['drifttest_drifted', 'drifttest_ref', 'drifttest_same'], $this->reader->listSchemas('drifttest\_%'));
    }

    public function testReadsColumnsAndIndexes(): void
    {
        $orders = $this->reader->read('drifttest_ref')->tables['orders'];

        self::assertSame('bigint unsigned', $orders->columns['id']->type);
        self::assertSame('auto_increment', $orders->columns['id']->extra);
        self::assertSame('tinyint(1)', $orders->columns['is_paid']->type);
        self::assertSame('CURRENT_TIMESTAMP', $orders->columns['created_at']->default);
        self::assertSame('', $orders->columns['created_at']->extra);
        self::assertSame(['customer_id', 'status'], $orders->indexes['idx_customer_status']->columns);
        self::assertTrue($orders->indexes['PRIMARY']->unique);
    }

    public function testIdenticalTenantsHaveNoDrift(): void
    {
        $diff = (new SchemaDiffer())->diff($this->reader->read('drifttest_ref'), $this->reader->read('drifttest_same'));

        self::assertSame([], $diff);
    }

    public function testFindsRealDriftAndIgnoresViews(): void
    {
        $diff = (new SchemaDiffer())->diff($this->reader->read('drifttest_ref'), $this->reader->read('drifttest_drifted'));

        self::assertSame([
            'missing column orders.is_paid (tinyint(1) NOT NULL DEFAULT 0)',
            'changed column orders.status: expected varchar(32) NOT NULL DEFAULT new, found varchar(16) NOT NULL DEFAULT new',
            'extra index orders.hotfix_created ((created_at))',
        ], array_map(static fn ($d) => $d->describe(), $diff));
    }
}
