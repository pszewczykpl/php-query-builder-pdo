<?php

declare(strict_types=1);

namespace App\Database;

abstract class Repository
{
    protected Connection $connection;
    protected string $table;
    protected string $primaryKey = 'id';

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    protected function query(): QueryBuilder
    {
        return new QueryBuilder($this->table, $this->connection);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->query()->orderBy($this->primaryKey, 'ASC')->get();
    }

    /**
     * @param int|string $id
     * @return array<string, mixed>|null
     */
    public function find($id): ?array
    {
        return $this->query()->where($this->primaryKey, '=', $id)->first();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): int
    {
        return $this->query()->insert($attributes);
    }

    /**
     * @param int|string $id
     * @param array<string, mixed> $attributes
     */
    public function update($id, array $attributes): int
    {
        return $this->query()->where($this->primaryKey, '=', $id)->update($attributes);
    }

    /**
     * @param int|string $id
     */
    public function delete($id): int
    {
        return $this->query()->where($this->primaryKey, '=', $id)->delete();
    }
}
