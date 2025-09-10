<?php

/**
 * Expert-level Database Class for PHP using PDO.
 *
 * Inspired by best practices, this class provides a robust, secure, and feature-rich
 * interface for all database interactions. It includes advanced CRUD operations,
 * transaction management, query logging, and a powerful select method.
 */
class Database {
    private $pdo;
    private $stmt;

    private $debugMode = false;
    private $queryLog = [];
    private $lastExecutedQuery = null;
    private $lastExecutedParams = [];

    /**
     * Database constructor.
     * Reads configuration from environment variables and establishes a PDO connection.
     */
    public function __construct() {
        $this->debugMode = $_ENV['DB_DEBUG'] ?? false;

        $host = $_ENV['DB_HOST'];
        $dbname = $_ENV['DB_NAME'];
        $username = $_ENV['DB_USER'];
        $password = $_ENV['DB_PASS'];
        $charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => $_ENV['DB_PERSISTENT'] ?? false,
        ];

        try {
            $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
            $this->pdo = new PDO($dsn, $username, $password, $options);
            $this->log("Database connected successfully");
        } catch (PDOException $e) {
            throw new Exception("Connection failed: " . $e->getMessage());
        }
    }

    // ===================================================================
    // ==================== CORE QUERY EXECUTION =========================
    // ===================================================================

    public function execute($sql, $params = []) {
        $startTime = microtime(true);

        try {
            $this->stmt = $this->pdo->prepare($sql);
            $this->stmt->execute($params);

            $this->lastExecutedQuery = $sql;
            $this->lastExecutedParams = $params;

            $executionTime = microtime(true) - $startTime;
            $this->log("EXECUTE", $sql, $params, $executionTime, $this->stmt->rowCount());

            return $this->stmt;
        } catch (PDOException $e) {
            $this->log("ERROR", $sql, $params, microtime(true) - $startTime, 0, $e->getMessage());
            throw new Exception("Query execution failed: " . $e->getMessage() . "\nSQL: " . $sql);
        }
    }

    // ===================================================================
    // ==================== FETCH METHODS ================================
    // ===================================================================

    public function findAll() {
        return $this->stmt->fetchAll();
    }

    public function find() {
        return $this->stmt->fetch();
    }

    public function findColumn() {
        return $this->stmt->fetchColumn();
    }

    // ===================================================================
    // ==================== ADVANCED SELECT ==============================
    // ===================================================================

    public function select($table, $options = []) {
        $columns = $options['columns'] ?? '*';
        if (is_array($columns)) {
            $columns = implode(', ', $columns);
        }

        $table_name = $table;
        $table_alias = '';
        if (preg_match('/^(\S+)\s+AS\s+(\S+)$/i', $table, $matches) || preg_match('/^(\S+)\s+(\S+)$/', $table, $matches)) {
            $table_name = $matches[1];
            $table_alias = ' AS `' . $matches[2] . '`';
        }

        $sql = "SELECT {$columns} FROM `{$table_name}`{$table_alias}";
        $params = [];

        if (!empty($options['joins'])) {
            foreach ($options['joins'] as $join) {
                $join_table = $join['table'];
                $join_table_name = $join_table;
                $join_table_alias = '';
                if (preg_match('/^(\S+)\s+AS\s+(\S+)$/i', $join_table, $matches) || preg_match('/^(\S+)\s+(\S+)$/', $join_table, $matches)) {
                    $join_table_name = $matches[1];
                    $join_table_alias = ' AS `' . $matches[2] . '`';
                }
                $sql .= " {$join['type']} `{$join_table_name}`{$join_table_alias} ON {$join['on']}";
            }
        }

        if (!empty($options['where'])) {
            $whereClause = $this->buildWhereClause($options['where']);
            $sql .= " WHERE {$whereClause['clause']}";
            $params = array_merge($params, $whereClause['params']);
        }

        if (!empty($options['group_by'])) {
            $sql .= " GROUP BY " . (is_array($options['group_by']) ? implode(', ', $options['group_by']) : $options['group_by']);
        }

        if (!empty($options['having'])) {
            $havingClause = $this->buildWhereClause($options['having']);
            $sql .= " HAVING {$havingClause['clause']}";
            $params = array_merge($params, $havingClause['params']);
        }

        if (!empty($options['order_by'])) {
            $sql .= " ORDER BY " . (is_array($options['order_by']) ? implode(', ', $options['order_by']) : $options['order_by']);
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

    public function count($table, $where = []) {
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

    public function insert($table, $data, $options = []) {
        $columns = implode('`, `', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));

        $sql = "INSERT INTO `{$table}` (`{$columns}`) VALUES ({$placeholders})";

        if (!empty($options['on_duplicate_key_update'])) {
            $updates = [];
            foreach ($options['on_duplicate_key_update'] as $key => $value) {
                $updates[] = "`{$key}` = VALUES(`{$key}`)";
            }
            $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
        }

        $this->execute($sql, $data);
        $lastId = $this->pdo->lastInsertId();
        return $lastId ?: true;
    }

    public function insertBatch($table, $data) {
        if (empty($data)) return 0;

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

        return $this->execute($sql, $flatData)->rowCount();
    }

    public function update($table, $data, $where) {
        $setParts = [];
        foreach (array_keys($data) as $key) {
            $setParts[] = "`{$key}` = :{$key}";
        }
        $setClause = implode(', ', $setParts);

        $whereClause = $this->buildWhereClause($where);
        $sql = "UPDATE `{$table}` SET {$setClause} WHERE {$whereClause['clause']}";

        $params = array_merge($data, $whereClause['params']);
        return $this->execute($sql, $params)->rowCount();
    }

    public function delete($table, $where) {
        $whereClause = $this->buildWhereClause($where);
        $sql = "DELETE FROM `{$table}` WHERE {$whereClause['clause']}";
        return $this->execute($sql, $whereClause['params'])->rowCount();
    }

    public function softDelete($table, $where, $deletedField = 'is_deleted') {
        return $this->update($table, [$deletedField => 1, 'deleted_at' => date('Y-m-d H:i:s')], $where);
    }

    // ===================================================================
    // ==================== TRANSACTION MANAGEMENT =======================
    // ===================================================================

    public function beginTransaction() {
        $this->pdo->beginTransaction();
        $this->log("BEGIN TRANSACTION");
    }

    public function commit() {
        $this->pdo->commit();
        $this->log("COMMIT");
    }

    public function rollback() {
        $this->pdo->rollback();
        $this->log("ROLLBACK");
    }

    public function transaction($callback) {
        try {
            $this->beginTransaction();
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Exception $e) {
            $this->rollback();
            throw $e;
        }
    }

    // ===================================================================
    // ==================== PAGINATION ===================================
    // ===================================================================

    public function paginate($table, $page = 1, $perPage = 15, $options = []) {
        $offset = ($page - 1) * $perPage;

        $countOptions = $options;
        unset($countOptions['order_by'], $countOptions['limit'], $countOptions['offset']);
        $total = $this->count($table, $countOptions['where'] ?? []);

        $options['limit'] = $perPage;
        $options['offset'] = $offset;
        $data = $this->select($table, $options);

        return [
            'data' => $data,
            'current_page' => (int)$page,
            'per_page' => (int)$perPage,
            'total' => $total,
            'last_page' => ceil($total / $perPage),
        ];
    }

    // ===================================================================
    // ==================== DEBUGGING & LOGGING ==========================
    // ===================================================================

    public function getLastQuery() {
        if (!$this->lastExecutedQuery) return null;

        $query = $this->lastExecutedQuery;
        $params = $this->lastExecutedParams;

        foreach ($params as $key => $value) {
            $quotedValue = is_null($value) ? 'NULL' : $this->pdo->quote($value);
            if (is_string($key)) {
                $query = str_replace(":$key", $quotedValue, $query);
            } else {
                $query = preg_replace('/?/', $quotedValue, $query, 1);
            }
        }
        return $query;
    }

    public function getQueryLog() {
        return $this->queryLog;
    }

    private function log($operation, $sql = null, $params = [], $executionTime = 0, $affectedRows = 0, $error = null) {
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

    private function buildWhereClause($where) {
        if (is_string($where)) {
            return ['clause' => $where, 'params' => []];
        }

        $clauses = [];
        $params = [];
        $paramCounter = 0;

        foreach ($where as $key => $value) {
            if (is_numeric($key)) {
                $clauses[] = $value;
                continue;
            }

            $escaped_key = '`' . str_replace('.', '`.`', $key) . '`';
            $paramKey = 'where_' . str_replace('.', '_', $key) . "_{$paramCounter}";

            if (is_array($value)) { // Handle IN, BETWEEN, etc.
                $operator = key($value);
                $operand = current($value);
                switch (strtoupper($operator)) {
                    case 'IN':
                    case 'NOT IN':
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

    public function getPdo() {
        return $this->pdo;
    }
}
