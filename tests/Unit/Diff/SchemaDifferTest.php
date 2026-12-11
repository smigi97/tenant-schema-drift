<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Unit\Diff;

use PHPUnit\Framework\TestCase;
use SchemaDrift\Diff\DifferenceType;
use SchemaDrift\Diff\SchemaDiffer;
use SchemaDrift\Schema\Column;
use SchemaDrift\Schema\Index;
use SchemaDrift\Schema\Schema;
use SchemaDrift\Schema\Table;

final class SchemaDifferTest extends TestCase
{
    private static function orders(array $extraColumns = [], ?array $indexes = null): Table
    {
        $columns = [
            'id' => new Column('id', 'bigint unsigned', false, null, 'auto_increment'),
            'customer_id' => new Column('customer_id', 'bigint unsigned', false, null),
            'status' => new Column('status', 'varchar(32)', false, "'new'"),
        ];
        foreach ($extraColumns as $column) {
            $columns[$column->name] = $column;
        }

        return new Table('orders', $columns, $indexes ?? [
            'PRIMARY' => new Index('PRIMARY', ['id'], true),
            'idx_customer' => new Index('idx_customer', ['customer_id'], false),
        ]);
    }

    private static function schema(string $name, Table ...$tables): Schema
    {
        $byName = [];
        foreach ($tables as $table) {
            $byName[$table->name] = $table;
        }

        return new Schema($name, $byName);
    }

    /** @return list<string> */
    private static function types(array $differences): array
    {
        return array_map(static fn ($d) => $d->type->value, $differences);
    }

    public function testIdenticalSchemasHaveNoDrift(): void
    {
        self::assertSame([], (new SchemaDiffer())->diff(self::schema('ref', self::orders()), self::schema('t1', self::orders())));
    }

    public function testMissingAndExtraTables(): void
    {
        $invoices = new Table('invoices', [], []);
        $legacy = new Table('legacy_export', [], []);

        $diff = (new SchemaDiffer())->diff(
            self::schema('ref', self::orders(), $invoices),
            self::schema('t1', self::orders(), $legacy),
        );

        self::assertSame(['missing_table', 'extra_table'], self::types($diff));
        self::assertSame('invoices', $diff[0]->table);
        self::assertSame('legacy_export', $diff[1]->table);
    }

    public function testMissingColumnFromAnUnappliedMigration(): void
    {
        $reference = self::schema('ref', self::orders([new Column('paid_at', 'datetime', true, null)]));

        $diff = (new SchemaDiffer())->diff($reference, self::schema('t1', self::orders()));

        self::assertCount(1, $diff);
        self::assertSame(DifferenceType::MissingColumn, $diff[0]->type);
        self::assertSame('missing column orders.paid_at (datetime NULL)', $diff[0]->describe());
    }

    public function testChangedColumnTypeAndNullability(): void
    {
        $tenant = self::orders([new Column('status', 'varchar(16)', true, "'new'")]);

        $diff = (new SchemaDiffer())->diff(self::schema('ref', self::orders()), self::schema('t1', $tenant));

        self::assertSame(['column_changed'], self::types($diff));
        self::assertSame(
            "changed column orders.status: expected varchar(32) NOT NULL DEFAULT 'new', found varchar(16) NULL DEFAULT 'new'",
            $diff[0]->describe(),
        );
    }

    public function testIndexDrift(): void
    {
        $tenant = self::orders(indexes: [
            'PRIMARY' => new Index('PRIMARY', ['id'], true),
            'idx_customer' => new Index('idx_customer', ['customer_id', 'status'], false),
            'hotfix_status' => new Index('hotfix_status', ['status'], false),
        ]);

        $diff = (new SchemaDiffer())->diff(self::schema('ref', self::orders()), self::schema('t1', $tenant));

        self::assertSame(['extra_index', 'index_changed'], self::types($diff));
    }

    public function testIndexColumnOrderMatters(): void
    {
        $reference = self::orders(indexes: ['idx' => new Index('idx', ['customer_id', 'status'], false)]);
        $tenant = self::orders(indexes: ['idx' => new Index('idx', ['status', 'customer_id'], false)]);

        self::assertSame(['index_changed'], self::types((new SchemaDiffer())->diff(self::schema('r', $reference), self::schema('t', $tenant))));
    }

    public function testColumnOrderIsIgnored(): void
    {
        $original = self::orders();
        $reordered = new Table('orders', array_reverse($original->columns, true), $original->indexes);

        self::assertSame([], (new SchemaDiffer())->diff(self::schema('r', $original), self::schema('t', $reordered)));
    }

    public function testIgnoredTablesSupportPatterns(): void
    {
        $diff = (new SchemaDiffer(['tmp_*', 'migrations']))->diff(
            self::schema('ref', self::orders(), new Table('migrations', [], [])),
            self::schema('t1', self::orders(), new Table('tmp_import_2024', [], [])),
        );

        self::assertSame([], $diff);
    }
}
