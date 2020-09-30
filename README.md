# PHP Query Builder & PDO Repository

A lightweight fluent SQL query builder, PDO SQLite connection wrapper, schema migration runner, and base repository layer written in pure PHP 7.4 using prepared statements.

## Features

- Fluent `QueryBuilder` supporting `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `WHERE` / `OR WHERE`, `INNER` / `LEFT JOIN`, `ORDER BY`, `LIMIT`, and `OFFSET`
- Always-parameterized SQL bindings to prevent SQL injection
- `Connection` PDO wrapper with clean transaction rollback helper
- Idempotent `MigrationRunner` tracking applied versions in `schema_migrations`
- Reusable `Repository` base class for CRUD operations

## Requirements

- PHP 7.4+
- `ext-pdo` (and `ext-pdo_sqlite` for SQLite integration tests)

## Running Tests

```bash
php tests/run.php
```

Example output:

```
[PASS] QueryBuilder generates parameterized SELECT, JOIN, WHERE, ORDER, LIMIT SQL
[PASS] QueryBuilder generates parameterized INSERT, UPDATE, and DELETE SQL
[PASS] MigrationRunner applies SQLite schema migrations idempotently
[PASS] Repository performs CRUD, joins, and transaction rollback on SQLite

Summary: 4 passed, 0 failed
```
