<?php

declare(strict_types=1);

namespace SchemaDrift\Reader;

use PDO;
use SchemaDrift\Schema\Column;
use SchemaDrift\Schema\Index;
use SchemaDrift\Schema\Schema;
use SchemaDrift\Schema\Table;
use SchemaDrift\Schema\TypeNormalizer;

/**
 * Reads schemas from information_schema over a single connection.
 *
 * In a database-per-tenant setup every tenant usually lives on the same server, so one
 * connection with read access to information_schema is enough to scan all of them.
 * Opening a connection per tenant would not scale to hundreds of tenants.
 */
final class MysqlSchemaReader implements SchemaReader
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /** @return list<string> schema names matching a LIKE pattern, e.g. "tenant\_%" */
    public function listSchemas(string $likePattern): array
    {
        $statement = $this->pdo->prepare(
            'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE ? ORDER BY SCHEMA_NAME'
        );
        $statement->execute([$likePattern]);

        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function read(string $schemaName): Schema
    {
        $tables = [];

        $statement = $this->pdo->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"
        );
        $statement->execute([$schemaName]);
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
            $tables[(string) $tableName] = ['columns' => [], 'indexes' => []];
        }

        $statement = $this->pdo->prepare(
            'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?'
        );
        $statement->execute([$schemaName]);
        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['TABLE_NAME'];
            if (!isset($tables[$table])) {
                continue; // views
            }
            $tables[$table]['columns'][(string) $row['COLUMN_NAME']] = new Column(
                (string) $row['COLUMN_NAME'],
                TypeNormalizer::normalize((string) $row['COLUMN_TYPE']),
                $row['IS_NULLABLE'] === 'YES',
                TypeNormalizer::normalizeDefault($row['COLUMN_DEFAULT'] === null ? null : (string) $row['COLUMN_DEFAULT']),
                TypeNormalizer::normalizeExtra((string) $row['EXTRA']),
            );
        }

        $statement = $this->pdo->prepare(
            'SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ?
             ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'
        );
        $statement->execute([$schemaName]);
        $indexColumns = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['TABLE_NAME'];
            $index = (string) $row['INDEX_NAME'];
            $indexColumns[$table][$index]['unique'] = (int) $row['NON_UNIQUE'] === 0;
            // Functional index parts have no column name in 8.0; keep a placeholder so they still count.
            $indexColumns[$table][$index]['columns'][] = $row['COLUMN_NAME'] === null ? '(expression)' : (string) $row['COLUMN_NAME'];
        }
        foreach ($indexColumns as $table => $indexes) {
            if (!isset($tables[$table])) {
                continue;
            }
            foreach ($indexes as $name => $index) {
                $tables[$table]['indexes'][$name] = new Index($name, $index['columns'], $index['unique']);
            }
        }

        $result = [];
        foreach ($tables as $name => $parts) {
            $result[$name] = new Table($name, $parts['columns'], $parts['indexes']);
        }
        ksort($result);

        return new Schema($schemaName, $result);
    }
}
