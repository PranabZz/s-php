<?php

namespace Sphp\Core;
use Sphp\Core\Database;


/* TODO */

class Models
{
    protected $table;

    protected $env;

    protected $db;

    protected $fillables = [];

    protected $hidden_fields;

    public function __construct(?Database $db = null)
    {
        $this->env = function_exists('app') && app()->has('config')
            ? app('config')
            : (file_exists(__DIR__ . '/../../app/config/config.php') ? require __DIR__ . '/../../app/config/config.php' : []);

        $this->db = $db ?? (function_exists('app') && app()->has('db')
            ? app('db')
            : new Database($this->env));
    }

    public static function __callStatic(string $method, array $arguments)
    {
        return (new static())->$method(...$arguments);
    }

    public static function create($request)
    {
        return (new static())->performCreate($request);
    }

    public static function update($request, $id)
    {
        return (new static())->performUpdate($request, $id);
    }

    public static function delete($id)
    {
        return (new static())->performDelete($id);
    }

    public static function select(array $columns, array $where = [], string $orderBy = '', int $limit = 0, int $offset = 0)
    {
        return (new static())->performSelect($columns, $where, $orderBy, $limit, $offset);
    }

    public static function count(array $where = []): int
    {
        return (new static())->performCount($where);
    }

    public static function paginate(int $page = 1, int $perPage = 15, array $where = [], string $orderBy = 'id DESC', array $columns = ['*']): array
    {
        return (new static())->performPaginate($page, $perPage, $where, $orderBy, $columns);
    }

    public static function findByID($id)
    {
        return (new static())->performFindByID($id);
    }

    public static function findOne(array $where)
    {
        return (new static())->performFindOne($where);
    }

    public function performCreate($request)
    {
        $data = array_intersect_key($request, array_flip($this->fillables));

        if (empty($data)) {
            throw new \Exception("No valid fields provided for insertion.");
        }

        $columns = implode(", ", array_keys($data));
        $placeholders = implode(", ", array_fill(0, count($data), "?"));

        $query = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        return $this->db->query($query, array_values($data));
    }

    public function performUpdate($request, $id)
    {
        $data = array_intersect_key($request, array_flip($this->fillables));
        if (empty($data)) {
            throw new \Exception("No valid fields provided for updating.");
        }

        $updateFields = implode(", ", array_map(function ($field) {
            return "$field = ?";
        }, array_keys($data)));

        $query = "UPDATE {$this->table} SET $updateFields WHERE id = ?";

        $params = array_values($data);
        $params[] = $id;

        $this->db->query($query, $params);
    }

    public function performDelete($id)
    {
        if (empty($id)) {
            throw new \Exception("No valid fields provided for updating.");
        }

        $query = "DELETE FROM {$this->table} WHERE id = ?";

        $params[] = $id;
        $this->db->query($query, $params);
    }

    public function performSelect(array $columns, array $where = [], string $orderBy = '', int $limit = 0, int $offset = 0)
    {
        if (empty($columns)) {
            throw new \Exception("No valid fields provided for selection.");
        }

        $columns_in_string = implode(', ', $columns);
        [$where_string, $params] = $this->buildWhereClause($where);

        $order_by_string = $orderBy ? "ORDER BY $orderBy" : '';
        $limit_string = $limit > 0 ? "LIMIT " . (int) $limit : '';
        $offset_string = ($limit > 0 && $offset > 0) ? "OFFSET " . (int) $offset : '';

        $query = "SELECT {$columns_in_string} FROM {$this->table} {$where_string} {$order_by_string} {$limit_string} {$offset_string}";
        $query = preg_replace('/\s+/', ' ', trim($query));

        return $this->db->query($query, $params);
    }

    public function performCount(array $where = []): int
    {
        [$where_string, $params] = $this->buildWhereClause($where);
        $query = trim("SELECT COUNT(*) AS cnt FROM {$this->table} {$where_string}");
        $rows = $this->db->query($query, $params);
        return (int) ($rows[0]['cnt'] ?? 0);
    }

    public function performPaginate(int $page = 1, int $perPage = 15, array $where = [], string $orderBy = 'id DESC', array $columns = ['*']): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $total = $this->performCount($where);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $data = $this->performSelect($columns, $where, $orderBy, $perPage, $offset);

        return [
            'data' => $data,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => $lastPage,
        ];
    }

    /**
     * Supports ['col' => $val] and [['col', 'OP', $val], ['col', 'IS NULL'], ['col', 'IN', [...]]].
     *
     * @return array{0: string, 1: array}
     */
    protected function buildWhereClause(array $where): array
    {
        if (empty($where)) {
            return ['', []];
        }

        $allowedOps = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'IS NULL', 'IS NOT NULL'];
        $conditions = [];
        $params = [];

        foreach ($where as $key => $value) {
            if (is_int($key) && is_array($value)) {
                $col = preg_replace('/[^a-zA-Z0-9_.]/', '', (string) ($value[0] ?? ''));
                $op = strtoupper(trim((string) ($value[1] ?? '=')));
                if ($col === '' || !in_array($op, $allowedOps, true)) {
                    throw new \InvalidArgumentException("Invalid WHERE clause operator [{$op}].");
                }

                if ($op === 'IS NULL' || $op === 'IS NOT NULL') {
                    $conditions[] = "{$col} {$op}";
                } elseif ($op === 'IN' || $op === 'NOT IN') {
                    $list = is_array($value[2] ?? null) ? array_values($value[2]) : [];
                    if (empty($list)) {
                        $conditions[] = $op === 'IN' ? '1 = 0' : '1 = 1';
                    } else {
                        $ph = implode(', ', array_fill(0, count($list), '?'));
                        $conditions[] = "{$col} {$op} ({$ph})";
                        array_push($params, ...$list);
                    }
                } else {
                    $conditions[] = "{$col} {$op} ?";
                    $params[] = $value[2] ?? null;
                }
            } else {
                $col = preg_replace('/[^a-zA-Z0-9_.]/', '', (string) $key);
                if ($value === null) {
                    $conditions[] = "{$col} IS NULL";
                } else {
                    $conditions[] = "{$col} = ?";
                    $params[] = $value;
                }
            }
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    public function performFindByID($id)
    {
        if (empty($id)) {
            throw new \Exception("No valid fields provided for selection.");
        }

        $query = "SELECT * FROM {$this->table} WHERE id = ?";
        $result = $this->db->query($query, [$id]);

        return $result[0] ?? null;
    }

    public function performFindOne(array $where)
    {
        $result = $this->performSelect(['*'], $where);
        return $result[0] ?? null;
    }
}
