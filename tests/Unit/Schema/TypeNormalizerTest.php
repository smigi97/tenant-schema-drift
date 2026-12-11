<?php

declare(strict_types=1);

namespace SchemaDrift\Tests\Unit\Schema;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SchemaDrift\Schema\TypeNormalizer;

final class TypeNormalizerTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function types(): iterable
    {
        yield 'int display width dropped' => ['int(11)', 'int'];
        yield 'unsigned bigint' => ['bigint(20) unsigned', 'bigint unsigned'];
        yield 'already normalised' => ['int unsigned', 'int unsigned'];
        yield 'tinyint(1) kept as boolean' => ['tinyint(1)', 'tinyint(1)'];
        yield 'other tinyint widths dropped' => ['tinyint(4)', 'tinyint'];
        yield 'zerofill keeps width' => ['int(5) unsigned zerofill', 'int(5) unsigned zerofill'];
        yield 'varchar untouched' => ['VARCHAR(255)', 'varchar(255)'];
        yield 'decimal untouched' => ['decimal(10,2)', 'decimal(10,2)'];
        yield 'enum untouched' => ["enum('a','b')", "enum('a','b')"];
    }

    #[DataProvider('types')]
    public function testNormalize(string $input, string $expected): void
    {
        self::assertSame($expected, TypeNormalizer::normalize($input));
    }

    public function testDefaultTimestampSpellingsAreEqual(): void
    {
        self::assertSame(TypeNormalizer::normalizeDefault('current_timestamp()'), TypeNormalizer::normalizeDefault('CURRENT_TIMESTAMP'));
        self::assertNull(TypeNormalizer::normalizeDefault(null));
        self::assertSame('0', TypeNormalizer::normalizeDefault('0'));
    }

    public function testExtraDropsDefaultGenerated(): void
    {
        self::assertSame('', TypeNormalizer::normalizeExtra('DEFAULT_GENERATED'));
        self::assertSame(
            TypeNormalizer::normalizeExtra('on update current_timestamp()'),
            TypeNormalizer::normalizeExtra('DEFAULT_GENERATED on update CURRENT_TIMESTAMP'),
        );
        self::assertSame('auto_increment', TypeNormalizer::normalizeExtra('auto_increment'));
    }
}
