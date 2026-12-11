<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use SchemaDrift\Diff\SchemaDiffer;
use SchemaDrift\Schema\Column;
use SchemaDrift\Schema\Index;
use SchemaDrift\Schema\Schema;
use SchemaDrift\Schema\Table;

final class SchemaJsonTest extends TestCase
{
    public function testSnapshotRoundTripsWithoutDrift(): void
    {
        $schema = new Schema('tenant_a', [
            'users' => new Table('users', [
                'id' => new Column('id', 'int unsigned', false, null, 'auto_increment'),
                'email' => new Column('email', 'varchar(191)', false, null),
                'deleted_at' => new Column('deleted_at', 'timestamp', true, null),
            ], [
                'PRIMARY' => new Index('PRIMARY', ['id'], true),
                'users_email_unique' => new Index('users_email_unique', ['email'], true),
            ]),
        ]);

        $restored = Schema::fromJson($schema->toJson());

        self::assertSame('tenant_a', $restored->name);
        self::assertSame([], (new SchemaDiffer())->diff($schema, $restored));
        self::assertSame($schema->toJson(), $restored->toJson());
    }
}
