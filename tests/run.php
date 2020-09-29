<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Autoloader.php';

use App\Autoloader;
use App\Database\Connection;
use App\Database\MigrationRunner;
use App\Database\QueryBuilder;
use App\Database\Repository;

Autoloader::register();

class UserRepository extends Repository
{
    protected string $table = 'users';
}

$passed = 0;
$failed = 0;

function assertSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%s: expected %s, got %s',
            $label,
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException($label . ': expected true');
    }
}

function runTest(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo sprintf("[PASS] %s\n", $name);
    } catch (Throwable $e) {
        $failed++;
        echo sprintf("[FAIL] %s: %s\n", $name, $e->getMessage());
    }
}

runTest('QueryBuilder generates parameterized SELECT, JOIN, WHERE, ORDER, LIMIT SQL', static function (): void {
    list($sql, $bindings) = QueryBuilder::table('orders')
        ->select(['orders.id', 'users.name', 'orders.total'])
        ->join('users', 'users.id', '=', 'orders.user_id')
        ->where('orders.status', '=', 'paid')
        ->orWhere('orders.total', '>=', 500)
        ->orderBy('orders.id', 'DESC')
        ->limit(10)
        ->offset(5)
        ->toSelectSql();

    assertSame(
        'SELECT orders.id, users.name, orders.total FROM orders INNER JOIN users ON users.id = orders.user_id WHERE orders.status = ? OR orders.total >= ? ORDER BY orders.id DESC LIMIT 10 OFFSET 5',
        $sql,
        'select sql'
    );
    assertSame(['paid', 500], $bindings, 'select bindings');
});

runTest('QueryBuilder generates parameterized INSERT, UPDATE, and DELETE SQL', static function (): void {
    list($insertSql, $insertBindings) = QueryBuilder::table('users')
        ->toInsertSql(['name' => 'Alice', 'role' => 'admin']);
    assertSame('INSERT INTO users (name, role) VALUES (?, ?)', $insertSql, 'insert sql');
    assertSame(['Alice', 'admin'], $insertBindings, 'insert bindings');

    list($updateSql, $updateBindings) = QueryBuilder::table('users')
        ->where('id', '=', 7)
        ->toUpdateSql(['role' => 'editor']);
    assertSame('UPDATE users SET role = ? WHERE id = ?', $updateSql, 'update sql');
    assertSame(['editor', 7], $updateBindings, 'update bindings');

    list($deleteSql, $deleteBindings) = QueryBuilder::table('users')
        ->where('active', '=', 0)
        ->toDeleteSql();
    assertSame('DELETE FROM users WHERE active = ?', $deleteSql, 'delete sql');
    assertSame([0], $deleteBindings, 'delete bindings');
});

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    runTest('MigrationRunner applies SQLite schema migrations idempotently', static function (): void {
        $conn = Connection::sqlite(':memory:');
        $runner = new MigrationRunner($conn);
        $migrations = [
            '001_create_users' => 'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE)',
            '002_create_posts' => 'CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT NOT NULL, FOREIGN KEY(user_id) REFERENCES users(id))',
        ];

        $firstRun = $runner->migrate($migrations);
        assertSame(['001_create_users', '002_create_posts'], $firstRun, 'both migrations applied');

        $secondRun = $runner->migrate($migrations);
        assertSame([], $secondRun, 're-running is idempotent');
    });

    runTest('Repository performs CRUD, joins, and transaction rollback on SQLite', static function (): void {
        $conn = Connection::sqlite(':memory:');
        (new MigrationRunner($conn))->migrate([
            '001_users' => 'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE)',
            '002_posts' => 'CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT NOT NULL)',
        ]);

        $users = new UserRepository($conn);
        $aliceId = $users->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $bobId = $users->create(['name' => 'Bob', 'email' => 'bob@example.com']);

        assertSame('Alice', $users->find($aliceId)['name'], 'find Alice');
        assertSame(2, count($users->all()), 'two users created');

        $users->update($bobId, ['name' => 'Robert']);
        assertSame('Robert', $users->find($bobId)['name'], 'updated Bob');

        QueryBuilder::table('posts', $conn)->insert(['user_id' => $aliceId, 'title' => 'PDO Guide']);
        $joined = QueryBuilder::table('posts', $conn)
            ->select(['posts.title', 'users.name AS author'])
            ->join('users', 'users.id', '=', 'posts.user_id')
            ->get();
        assertSame(1, count($joined), 'join returned 1 row');
        assertSame('Alice', $joined[0]['author'], 'joined author matches');

        $rolledBack = false;
        try {
            $conn->transaction(static function (Connection $c) use ($users): void {
                $users->create(['name' => 'Temp', 'email' => 'temp@example.com']);
                throw new RuntimeException('Force rollback');
            });
        } catch (RuntimeException $e) {
            $rolledBack = true;
        }
        assertTrue($rolledBack, 'transaction exception caught');
        assertSame(2, count($users->all()), 'rollback preserved 2 users');

        assertSame(1, $users->delete($bobId), 'deleted 1 row');
        assertSame(1, count($users->all()), '1 user remaining');
    });
}

echo sprintf("\nSummary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
