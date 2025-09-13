<?php

declare(strict_types=1);

/**
 * Expert-level Database Class for PHP using PDO.
 *
 * This class provides a robust, secure, and feature-rich interface for database interactions,
 * built upon modern PHP features and best practices, adapted for PHP 7.4+ compatibility.
 */
final class Database
{
    private bool $debugMode;
    private PDO $pdo;

    private ?PDOStatement $stmt = null;
    private array $queryLog = [];
    private ?string $lastExecutedQuery = null;
    private array $lastExecutedParams = [];

    /**
     * Database constructor.
     * Establishes a PDO connection using a configuration array.
     */
    public function __construct(bool $debugMode, PDO $pdo)
    {
        $this->debugMode = TRUE;
        $this->pdo = $pdo;
        $this->log("Database connected successfully");
    }

    /**
     * Creates a new Database instance from environment variables.
     */
    public static function fromEnv(): self
    {
        $debugMode = ($_ENV['DB_DEBUG'] ?? 'false') === 'true';
        $persistent = ($_ENV['DB_PERSISTENT'] ?? 'false') === 'true';

        $host = $_ENV['DB_HOST'] ?? 'localhost';
        $dbname = $_ENV['DB_NAME'] ?? 'test';
        $username = $_ENV['DB_USER'] ?? 'root';
        $password = $_ENV['DB_PASS'] ?? '';
        $charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => $persistent,
        ];

        try {
            $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
            $pdo = new PDO($dsn, $username, $password, $options);
        } catch (PDOException $e) {
            // In a real application, you would log this error, not expose it.
            throw new PDOException("Connection failed: " . $e->getMessage(), (int)$e->getCode());
        }

        return new self($debugMode, $pdo);
    }

    // ... (The rest of the file remains the same as the previous version I wrote)
    // ===================================================================
    // ==================== CORE QUERY EXECUTION =========================
    // ===================================================================

    public function execute(string $sql, array $params = []): self
    {
        $startTime = microtime(true);

        try {
            $this->stmt = $this->pdo->prepare($sql);
            $this->stmt->execute($params);

            $this->lastExecutedQuery = $sql;
            $this->lastExecutedParams = $params;

            $executionTime = microtime(true) - $startTime;
            $this->log("EXECUTE", $sql, $params, $executionTime, $this->stmt->rowCount());

            return $this;
        } catch (PDOException $e) {
            $this->log("ERROR", $sql, $params, microtime(true) - $startTime, 0, $e->getMessage());
            throw new PDOException("Query failed: " . $e->getMessage() . "\nSQL: " . $sql, (int)$e->getCode());
        }
    }

    // ===================================================================
    // ==================== FETCH METHODS ================================
    // ===================================================================

    public function findAll(): array
    {
        return $this->stmt ? $this->stmt->fetchAll() : [];
    }

    public function find(): ?array
    {
        $result = $this->stmt ? $this->stmt->fetch() : false;
        return $result === false ? null : $result;
    }

    public function findColumn(int $column = 0)
    {
        return $this->stmt ? $this->stmt->fetchColumn($column) : null;
    }

    // ===================================================================
    // ==================== ADVANCED SELECT ==============================
    // ===================================================================

    public function select(string $table, array $options = [])
    {
        $columns = '*' ;
        if(isset($options['columns']) && is_array($options['columns'])) {
            $columns = implode(', ', $options['columns']);
        } elseif(isset($options['columns'])) {
            $columns = $options['columns'];
        }

        // Parse table name and alias
        $table_parts = explode(' ', $table);
        $table_name = '`' . $table_parts[0] . '`';
        $table_alias = isset($table_parts[1]) ? ' AS `' . $table_parts[1] . '`' : '';
        $sql = "SELECT {$columns} FROM {$table_name}{$table_alias}";

        $params = [];

        if (!empty($options['joins'])) {
            foreach ($options['joins'] as $join) {
                // Parse join table name and alias
                $join_table_parts = explode(' ', $join['table']);
                $join_table_name = '`' . $join_table_parts[0] . '`';
                $join_table_alias = isset($join_table_parts[1]) ? ' AS `' . $join_table_parts[1] . '`' : '';
                // The 'type' should contain the full join command (e.g., 'INNER JOIN')
                $sql .= " {$join['type']} {$join_table_name}{$join_table_alias} ON {$join['on']}";
            }
        }

        if (!empty($options['where'])) {
            $whereClause = $this->buildWhereClause($options['where']);
            $sql .= " WHERE {$whereClause['clause']}";
            $params = array_merge($params, $whereClause['params']);
        }

        if (!empty($options['group_by'])) {
            $groupBy = is_array($options['group_by']) ? implode(', ', $options['group_by']) : $options['group_by'];
            $sql .= " GROUP BY {$groupBy}";
        }

        if (!empty($options['having'])) {
            $havingClause = $this->buildWhereClause($options['having']);
            $sql .= " HAVING {$havingClause['clause']}";
            $params = array_merge($params, $havingClause['params']);
        }

        if (!empty($options['order_by'])) {
            $orderBy = is_array($options['order_by']) ? implode(', ', $options['order_by']) : $options['order_by'];
            $sql .= " ORDER BY {$orderBy}";
        }

        if (isset($options['limit'])) {
            $sql .= " LIMIT " . (int)$options['limit'];
            if (isset($options['offset'])) {
                $sql .= " OFFSET " . (int)$options['offset'];
            }
        }

        $this->execute($sql, $params);

        if (!empty($options['single'])) {
            return $this->find();
        }
        return $this->findAll();
    }

    public function count(string $table, array $where = []): int
    {
        $options = ['columns' => 'COUNT(*) as count', 'single' => true];
        if (!empty($where)) {
            $options['where'] = $where;
        }
        $result = $this->select($table, $options);
        return (int)($result['count'] ?? 0);
    }

    // ===================================================================
    // ==================== CRUD OPERATIONS ==============================
    // ===================================================================

    public function insert(string $table, array $data)
    {
        $columns = implode('`, `', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));

        $sql = "INSERT INTO `{$table}` (`{$columns}`) VALUES ({$placeholders})";

        $this->execute($sql, $data);
        $lastId = $this->pdo->lastInsertId();
        return $lastId ? (int)$lastId : true;
    }

    public function insertBatch(string $table, array $data): int
    {
        if (empty($data)) {
            return 0;
        }

        $columns = array_keys($data[0]);
        $columnStr = '`' . implode('`, `', $columns) . '`';
        $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
        $allPlaceholders = implode(',', array_fill(0, count($data), $placeholders));

        $sql = "INSERT INTO `{$table}` ({$columnStr}) VALUES {$allPlaceholders}";

        $flatData = [];
        foreach ($data as $row) {
            foreach ($columns as $col) {
                $flatData[] = $row[$col] ?? null;
            }
        }

        return $this->execute($sql, $flatData)->getRowCount();
    }

    public function update(string $table, array $data, array $where): int
    {
        $setParts = [];
        foreach (array_keys($data) as $key) {
            $setParts[] = "`{$key}` = :{$key}";
        }
        $setClause = implode(', ', $setParts);

        $whereClause = $this->buildWhereClause($where);
        $sql = "UPDATE `{$table}` SET {$setClause} WHERE {$whereClause['clause']}";

        $params = array_merge($data, $whereClause['params']);
        return $this->execute($sql, $params)->getRowCount();
    }

    public function delete(string $table, array $where): int
    {
        $whereClause = $this->buildWhereClause($where);
        $sql = "DELETE FROM `{$table}` WHERE {$whereClause['clause']}";
        return $this->execute($sql, $whereClause['params'])->getRowCount();
    }

    public function softDelete(string $table, array $where, string $deletedField = 'is_deleted'): int
    {
        $data = [
            $deletedField => 1,
            'deleted_at' => date('Y-m-d H:i:s')
        ];
        return $this->update($table, $data, $where);
    }
    
    public function getRowCount(): int
    {
        return $this->stmt ? $this->stmt->rowCount() : 0;
    }

    // ===================================================================
    // ==================== TRANSACTION MANAGEMENT =======================
    // ===================================================================

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
        $this->log("BEGIN TRANSACTION");
    }

    public function commit(): void
    {
        $this->pdo->commit();
        $this->log("COMMIT");
    }

    public function rollback(): void
    {
        $this->pdo->rollback();
        $this->log("ROLLBACK");
    }

    public function transaction(callable $callback)
    {
        try {
            $this->beginTransaction();
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Exception $e) {
            $this->rollback();
            throw $e; // Re-throw the exception after rolling back
        }
    }

    // ===================================================================
    // ==================== PAGINATION ===================================
    // ===================================================================

    public function paginate(string $table, int $page = 1, int $perPage = 15, array $options = []): array
    {
        $offset = ($page - 1) * $perPage;

        $countOptions = $options;
        unset($countOptions['order_by'], $countOptions['limit'], $countOptions['offset']);
        $total = $this->count($table, $countOptions['where'] ?? []);

        $options['limit'] = $perPage;
        $options['offset'] = $offset;
        $data = $this->select($table, $options);

        return [
            'data' => $data,
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => (int)ceil($total / $perPage),
        ];
    }

    // ===================================================================
    // ==================== DEBUGGING & LOGGING ==========================
    // ===================================================================

    public function getLastQuery(): ?string
    {
        if ($this->lastExecutedQuery === null) {
            return null;
        }

        $query = $this->lastExecutedQuery;
        $params = $this->lastExecutedParams;

        foreach ($params as $key => $value) {
            $quotedValue = is_null($value) ? 'NULL' : $this->pdo->quote((string)$value);
            if (is_string($key)) {
                $query = str_replace($key, $quotedValue, $query);
            } else {
                $query = preg_replace('/?/', $quotedValue, $query, 1);
            }
        }
        return $query;
    }

    public function getQueryLog(): array
    {
        return $this->queryLog;
    }

    private function log(
        string $operation,
        ?string $sql = null,
        array $params = [],
        float $executionTime = 0.0,
        int $affectedRows = 0,
        ?string $error = null
    ): void {
        if ($this->debugMode) {
            $this->queryLog[] = [
                'operation' => $operation,
                'sql' => $sql,
                'params' => $params,
                'execution_time' => round($executionTime, 4),
                'affected_rows' => $affectedRows,
                'error' => $error,
                'timestamp' => date('Y-m-d H:i:s'),
            ];
        }
    }

    // ===================================================================
    // ==================== HELPER METHODS ===============================
    // ===================================================================

    private function buildWhereClause($where): array
    {
        if (is_string($where)) {
            return ['clause' => $where, 'params' => []];
        }

        $clauses = [];
        $params = [];
        $paramCounter = 0;

        foreach ($where as $key => $value) {
            if (is_int($key)) {
                $clauses[] = $value; // Raw clause
                continue;
            }

            // Correctly handle and escape column names with table aliases (e.g., 'table.column')
            if (strpos($key, '.') !== false) {
                $parts = explode('.', $key);
                $escaped_key = '`' . implode('`.`', $parts) . '`';
            } else {
                $escaped_key = '`' . $key . '`';
            }

            $paramKey = 'where_' . preg_replace('/[^a-zA-Z0-9_]/', '', $key) . "__" . $paramCounter;

            if (is_array($value)) {
                $operator = key($value);
                $operand = current($value);
                switch (strtoupper($operator)) {
                    case 'IN':
                    case 'NOT IN':
                        if (empty($operand)) {
                            $clauses[] = ($operator === 'IN') ? '0=1' : '1=1'; // Avoid SQL error on empty IN ()
                            continue 2;
                        }
                        $placeholders = [];
                        foreach ($operand as $i => $v) {
                            $pKey = ":{$paramKey}_{$i}";
                            $placeholders[] = $pKey;
                            $params[$pKey] = $v;
                        }
                        $clauses[] = "{$escaped_key} {$operator} (" . implode(',', $placeholders) . ")";
                        break;
                    case 'BETWEEN':
                        $pKey1 = ":{$paramKey}_1";
                        $pKey2 = ":{$paramKey}_2";
                        $clauses[] = "{$escaped_key} BETWEEN {$pKey1} AND {$pKey2}";
                        $params[$pKey1] = $operand[0];
                        $params[$pKey2] = $operand[1];
                        break;
                    default: // LIKE, >, <, etc.
                        $clauses[] = "{$escaped_key} {$operator} :{$paramKey}";
                        $params[$paramKey] = $operand;
                }
            } else { // Simple equality
                $clauses[] = "{$escaped_key} = :{$paramKey}";
                $params[$paramKey] = $value;
            }
            $paramCounter++;
        }

        return [
            'clause' => implode(' AND ', $clauses),
            'params' => $params
        ];
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }
}
