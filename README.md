# tenant-schema-drift

[![CI](https://github.com/smigi97/tenant-schema-drift/actions/workflows/ci.yml/badge.svg)](https://github.com/smigi97/tenant-schema-drift/actions/workflows/ci.yml)

> **Personal portfolio project.** A small tool for a problem I have run into on
> database-per-tenant systems: after enough deploys, a few tenant databases quietly stop
> matching the others. It is not used in production; it is tested against real MySQL 8.0
> and 8.4 in CI.

`schema-drift` compares every tenant database on a MySQL server with a reference (a
template tenant, or a JSON snapshot committed to your repo) and reports missing or extra
tables, columns and indexes, and columns or indexes whose definition changed.

```
$ schema-drift check --dsn='mysql:host=127.0.0.1' --user=readonly \
    --reference=tenant_template --tenants='tenant\_%'

Compared 2 tenant(s) against tenant_template: 1 drifted, 1 clean.

tenant_globex (3)
  - missing column invoices.paid_at (datetime NULL)
  - changed column invoices.total: expected decimal(12,2) NOT NULL, found decimal(10,2) NOT NULL
  - changed index invoices.uq_number: expected UNIQUE (number), found (number)
```

Exit code `0` means no drift, `1` means drift, `2` means an error, so it can gate a
deploy or run nightly in CI. `--format=json` gives machine-readable output.

## Run it

```bash
composer install
export SCHEMA_DRIFT_PASSWORD=…   # read from env so it stays out of shell history and `ps`

# Compare against a template tenant
bin/schema-drift check --dsn='mysql:host=127.0.0.1' --user=readonly \
  --reference=tenant_template --tenants='tenant\_%' --ignore='migrations,tmp_*'

# Or freeze the expected schema into a file and compare against that
bin/schema-drift snapshot --dsn='mysql:host=127.0.0.1' --user=readonly tenant_template > schema.json
bin/schema-drift check --dsn='mysql:host=127.0.0.1' --user=readonly \
  --reference-file=schema.json --tenants='tenant\_%'
```

With Docker: `docker build -t schema-drift . && docker run --rm --network host -e SCHEMA_DRIFT_PASSWORD schema-drift check …`

The user only needs `SELECT` on `information_schema`; the tool never reads table data
and runs no DDL.

## Tests

```bash
vendor/bin/phpunit --testsuite unit

# Integration tests need a MySQL server they may create and drop databases on:
SCHEMA_DRIFT_TEST_DSN='mysql:host=127.0.0.1' SCHEMA_DRIFT_TEST_USER=root \
SCHEMA_DRIFT_TEST_PASSWORD=root vendor/bin/phpunit --testsuite integration
```

CI runs the unit suite on PHP 8.3 and 8.4 and the integration suite against MySQL 8.0
and 8.4 service containers.

## Design decision: normalise before comparing

A naive comparison of `information_schema` output reports drift that is not real.
The biggest source is MySQL itself: 8.0.19+ stopped reporting integer display widths, so
a table created on 5.7 says `int(11)` and the same table on 8.0 says `int`. Defaults and
`EXTRA` differ too (`current_timestamp()` vs `CURRENT_TIMESTAMP`, `DEFAULT_GENERATED`).
On a fleet where tenants were created over several years and server versions, that noise
hides the one column that actually matters.

So every type, default and extra value goes through `TypeNormalizer` first. It drops
display widths, except where they still carry meaning (`tinyint(1)` as a boolean, and
`ZEROFILL` columns). The trade-off is that the tool cannot tell you that two tenants
differ *only* in display width; I think that is the right call, because that difference
has no effect on stored data or queries.

A second deliberate choice: **column order is not compared**, index column order is.
Column order rarely breaks anything and fixing it means rebuilding a large table, while
index column order changes which queries can use the index.

## Not in scope

PostgreSQL, foreign keys, triggers, generating `ALTER` statements to fix drift. Foreign
keys and a "suggest fix" mode would be the next additions.

## Stack

PHP 8.3/8.4 · PDO MySQL · no framework (a hand-rolled option parser for two commands) ·
PHPUnit 11 · MySQL 8.0/8.4 · Docker · GitHub Actions

## Licence

MIT
