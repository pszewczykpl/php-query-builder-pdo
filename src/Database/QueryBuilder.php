<?php

declare(strict_types=1);

namespace App\Database;

use InvalidArgumentException;

class QueryBuilder
{
    private ?Connection $connection;
    private string $table;

    /** @var string[] */
    private array $columns = ['*'];

    /** @var array<int, array{boolean: string, column: string, operator: string, value: mixed}> */
    private array $wheres = [];

    /** @var array<int, array{type: string, table: string, first: string, operator: string, second: string}> */
    private array $joins = [];

    /** @var array<int, array{column: string, direction: string}> */
    private array $orders = [];

    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(string $table, ?Connection $connection = null)
    {
        $this->table = $table;
        $this->connection = $connection;
    }

    public static function table(string $table, ?Connection $connection = null): self
    {
        return new self($table, $connection);
    }

    /**
     * @param string[] $columns
     */
    public function select(array $columns): self
    {
        $this->columns = count($columns) > 0 ? $columns : ['*'];
        return $this;
    }

    /**
     * @param mixed $value
     */
    public function where(string $column, string $operator, $value): self
    {
        return $this->addWhere('AND', $column, $operator, $value);
    }

    /**
     * @param mixed $value
     */
    public function orWhere(string $column, string $operator, $value): self
    {
        return $this->addWhere('OR', $column, $operator, $value);
    }

    public function join(string $table, string $first, string $operator, string $second, string $type = 'INNER'): self
    {
        $this->joins[] = [
            'type' => strtoupper($type),
            'table' => $table,
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
        ];
        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'LEFT');
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $dir = strtoupper($direction);
        if (!in_array($dir, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Order direction must be ASC or DESC.');
        }
        $this->orders[] = ['column' => $column, 'direction' => $dir];
        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('LIMIT must be non-negative.');
        }
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('OFFSET must be non-negative.');
        }
        $this->offset = $offset;
        return $this;
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    public function toSelectSql(): array
    {
        $bindings = [];
        $sql = 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->table;

        foreach ($this->joins as $join) {
            $sql .= sprintf(
                ' %s JOIN %s ON %s %s %s',
                $join['type'],
                $join['table'],
                $join['first'],
                $join['operator'],
                $join['second']
            );
        }

        $sql .= $this->compileWhereClause($bindings);

        if (count($this->orders) > 0) {
            $parts = [];
            foreach ($this->orders as $order) {
                $parts[] = $order['column'] . ' ' . $order['direction'];
            }
            $sql .= ' ORDER BY ' . implode(', ', $parts);
        }

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }
        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return [$sql, $bindings];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: string, 1: array<int, mixed>}
     */
    public function toInsertSql(array $data): array
    {
        if (count($data) === 0) {
            throw new InvalidArgumentException('Insert data cannot be empty.');
        }
        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );
        return [$sql, array_values($data)];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: string, 1: array<int, mixed>}
     */
    public function toUpdateSql(array $data): array
    {
        if (count($data) === 0) {
            throw new InvalidArgumentException('Update data cannot be empty.');
        }
        $sets = [];
        $bindings = [];
        foreach ($data as $column => $value) {
            $sets[] = $column . ' = ?';
            $bindings[] = $value;
        }
        $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $sets);
        $sql .= $this->compileWhereClause($bindings);
        return [$sql, $bindings];
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    public function toDeleteSql(): array
    {
        $bindings = [];
        $sql = 'DELETE FROM ' . $this->table . $this->compileWhereClause($bindings);
        return [$sql, $bindings];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get(): array
    {
        $conn = $this->requireConnection();
        list($sql, $bindings) = $this->toSelectSql();
        return $conn->fetchAll($sql, $bindings);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $this->limit(1);
        $conn = $this->requireConnection();
        list($sql, $bindings) = $this->toSelectSql();
        return $conn->fetchOne($sql, $bindings);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $conn = $this->requireConnection();
        list($sql, $bindings) = $this->toInsertSql($data);
        $conn->execute($sql, $bindings);
        return (int) $conn->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(array $data): int
    {
        $conn = $this->requireConnection();
        list($sql, $bindings) = $this->toUpdateSql($data);
        return $conn->execute($sql, $bindings)->rowCount();
    }

    public function delete(): int
    {
        $conn = $this->requireConnection();
        list($sql, $bindings) = $this->toDeleteSql();
        return $conn->execute($sql, $bindings)->rowCount();
    }

    /**
     * @param mixed $value
     */
    private function addWhere(string $boolean, string $column, string $operator, $value): self
    {
        $allowed = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE'];
        $op = strtoupper(trim($operator));
        if (!in_array($op, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported WHERE operator "%s".', $operator));
        }

        $this->wheres[] = [
            'boolean' => $boolean,
            'column' => $column,
            'operator' => $op,
            'value' => $value,
        ];
        return $this;
    }

    /**
     * @param array<int, mixed> $bindings
     */
    private function compileWhereClause(array &$bindings): string
    {
        if (count($this->wheres) === 0) {
            return '';
        }

        $parts = [];
        foreach ($this->wheres as $index => $where) {
            $prefix = $index === 0 ? '' : $where['boolean'] . ' ';
            $parts[] = sprintf('%s%s %s ?', $prefix, $where['column'], $where['operator']);
            $bindings[] = $where['value'];
        }

        return ' WHERE ' . implode(' ', $parts);
    }

    private function requireConnection(): Connection
    {
        if ($this->connection === null) {
            throw new InvalidArgumentException('No database Connection attached to QueryBuilder.');
        }
        return $this->connection;
    }
}
