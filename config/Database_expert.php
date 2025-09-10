<?php

class DatabaseManager {
    private $pdo;
    private $host;
    private $dbname;
    private $username;
    private $password;
    private $charset;
    private $options;
    private $lastInsertId;
    private $queryLog = [];
    private $debugMode = false;
    private $lastExecutedQuery = null;
    private $lastExecutedParams = [];
    private $queryCount = 0;
    private $totalExecutionTime = 0;
    private $connectionPool = [];
    private $cacheEnabled = false;
    private $queryCache = [];
    private $cacheExpiry = 3600; // 1 hour

    public function __construct($config = []) {
        $this->host = $config['host'] ?? 'localhost';
        $this->dbname = $config['dbname'] ?? '';
        $this->username = $config['username'] ?? '';
        $this->password = $config['password'] ?? '';
        $this->charset = $config['charset'] ?? 'utf8mb4';
        
        $this->options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$this->charset}",
            PDO::ATTR_PERSISTENT => $config['persistent'] ?? false,
            PDO::ATTR_TIMEOUT => $config['timeout'] ?? 30
        ];
        
        $this->debugMode = $config['debug'] ?? false;
        $this->cacheEnabled = $config['cache'] ?? false;
        $this->cacheExpiry = $config['cache_expiry'] ?? 3600;
        $this->connect();
    }

    // ==================== CONNECTION MANAGEMENT ====================
    
    private function connect() {
        try {
            $dsn = "mysql:host={$this->host};dbname={$this->dbname};charset={$this->charset}";
            $this->pdo = new PDO($dsn, $this->username, $this->password, $this->options);
            $this->log("Database connected successfully");
        } catch (PDOException $e) {
            throw new Exception("Connection failed: " . $e->getMessage());
        }
    }

    public function reconnect() {
        $this->pdo = null;
        $this->connect();
    }

    public function getPdo() {
        return $this->pdo;
    }

    // ==================== QUERY EXECUTION TRACKING ====================
    
    public function getLastExecutedQuery() {
        return $this->lastExecutedQuery;
    }

    public function getLastExecutedParams() {
        return $this->lastExecutedParams;
    }

    public function getLastExecutedQueryWithParams() {
        if (!$this->lastExecutedQuery) {
            return null;
        }

        $query = $this->lastExecutedQuery;
        $params = $this->lastExecutedParams;

        // Replace named parameters
        foreach ($params as $key => $value) {
            if (is_string($key)) {
                $placeholder = is_numeric(substr($key, 0, 1)) ? ":$key" : ":$key";
                $quotedValue = is_null($value) ? 'NULL' : $this->pdo->quote($value);
                $query = str_replace($placeholder, $quotedValue, $query);
            }
        }

        // Replace positional parameters
        $positionalParams = array_values(array_filter($params, function($key) {
            return is_numeric($key);
        }, ARRAY_FILTER_USE_KEY));

        foreach ($positionalParams as $value) {
            $quotedValue = is_null($value) ? 'NULL' : $this->pdo->quote($value);
            $query = preg_replace('/\?/', $quotedValue, $query, 1);
        }

        return $query;
    }

    public function getQueryStats() {
        return [
            'total_queries' => $this->queryCount,
            'total_execution_time' => $this->totalExecutionTime,
            'average_execution_time' => $this->queryCount > 0 ? $this->totalExecutionTime / $this->queryCount : 0,
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }

    public function resetStats() {
        $this->queryCount = 0;
        $this->totalExecutionTime = 0;
        $this->queryLog = [];
        $this->queryCache = [];
    }

    // ==================== ENHANCED QUERY EXECUTION ====================
    
    private function executeQuery($sql, $params = [], $fetchMode = 'all') {
        $startTime = microtime(true);
        $cacheKey = $this->cacheEnabled ? md5($sql . serialize($params)) : null;
        
        // Check cache for SELECT queries
        if ($this->cacheEnabled && stripos(trim($sql), 'SELECT') === 0) {
            if (isset($this->queryCache[$cacheKey]) && 
                time() - $this->queryCache[$cacheKey]['timestamp'] < $this->cacheExpiry) {
                return $this->queryCache[$cacheKey]['data'];
            }
        }

        try {
            $stmt = $this->prepare($sql);
            $result = $stmt->execute($params);
            
            $this->lastExecutedQuery = $sql;
            $this->lastExecutedParams = $params;
            $this->queryCount++;
            
            $executionTime = microtime(true) - $startTime;
            $this->totalExecutionTime += $executionTime;
            
            $data = null;
            switch ($fetchMode) {
                case 'all':
                    $data = $stmt->fetchAll();
                    break;
                case 'row':
                    $data = $stmt->fetch();
                    break;
                case 'column':
                    $data = $stmt->fetchColumn();
                    break;
                case 'count':
                    $data = $stmt->rowCount();
                    break;
                default:
                    $data = $result;
            }
            
            // Cache SELECT results
            if ($this->cacheEnabled && stripos(trim($sql), 'SELECT') === 0 && $cacheKey) {
                $this->queryCache[$cacheKey] = [
                    'data' => $data,
                    'timestamp' => time()
                ];
            }
            
            $this->log("EXECUTE", $sql, $params, $executionTime, $stmt->rowCount());
            
            return $data;
            
        } catch (PDOException $e) {
            $this->log("ERROR", $sql, $params, microtime(true) - $startTime, 0, $e->getMessage());
            throw new Exception("Query execution failed: " . $e->getMessage() . "\nSQL: " . $sql);
        }
    }

    // ==================== BASIC CRUD OPERATIONS (Enhanced) ====================
    
    public function insert($table, $data, $options = []) {
        $columns = implode(',', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        
        $sql = "INSERT INTO `{$table}` ({$columns}) VALUES ({$placeholders})";
        
        if (!empty($options['ignore'])) {
            $sql = str_replace('INSERT', 'INSERT IGNORE', $sql);
        }
        
        if (!empty($options['on_duplicate_key_update'])) {
            $updates = [];
            foreach ($options['on_duplicate_key_update'] as $key => $value) {
                $updates[] = "`{$key}` = VALUES(`{$key}`)";
            }
            $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
        }
        
        $this->executeQuery($sql, $data, 'count');
        $this->lastInsertId = $this->pdo->lastInsertId();
        
        return $this->lastInsertId ?: true;
    }

    public function insertBatch($table, $data, $options = []) {
        if (empty($data)) return false;
        
        $batchSize = $options['batch_size'] ?? 1000;
        $totalInserted = 0;
        
        for ($i = 0; $i < count($data); $i += $batchSize) {
            $batch = array_slice($data, $i, $batchSize);
            $columns = array_keys($batch[0]);
            $columnStr = implode(',', $columns);
            $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
            $allPlaceholders = implode(',', array_fill(0, count($batch), $placeholders));
            
            $sql = "INSERT INTO `{$table}` ({$columnStr}) VALUES {$allPlaceholders}";
            
            if (!empty($options['ignore'])) {
                $sql = str_replace('INSERT', 'INSERT IGNORE', $sql);
            }
            
            $flatData = [];
            foreach ($batch as $row) {
                foreach ($columns as $col) {
                    $flatData[] = $row[$col] ?? null;
                }
            }
            
            $inserted = $this->executeQuery($sql, $flatData, 'count');
            $totalInserted += $inserted;
        }
        
        return $totalInserted;
    }

    public function update($table, $data, $where, $options = []) {
        $setParts = [];
        foreach (array_keys($data) as $key) {
            $setParts[] = "`{$key}` = :{$key}";
        }
        $setClause = implode(', ', $setParts);
        
        $whereClause = $this->buildWhereClause($where);
        $sql = "UPDATE `{$table}` SET {$setClause} WHERE {$whereClause['clause']}";
        
        if (!empty($options['limit'])) {
            $sql .= " LIMIT " . intval($options['limit']);
        }
        
        $params = array_merge($data, $whereClause['params']);
        return $this->executeQuery($sql, $params, 'count');
    }

    public function delete($table, $where, $options = []) {
        $whereClause = $this->buildWhereClause($where);
        $sql = "DELETE FROM `{$table}` WHERE {$whereClause['clause']}";
        
        if (!empty($options['limit'])) {
            $sql .= " LIMIT " . intval($options['limit']);
        }
        
        return $this->executeQuery($sql, $whereClause['params'], 'count');
    }

    public function softDelete($table, $where, $deletedField = 'is_deleted', $options = []) {
        $updateData = [
            $deletedField => 1,
            'deleted_at' => date('Y-m-d H:i:s')
        ];
        
        if (!empty($options['deleted_by'])) {
            $updateData['deleted_by'] = $options['deleted_by'];
        }
        
        return $this->update($table, $updateData, $where);
    }

    // ==================== ADVANCED READ OPERATIONS ====================
    
    public function select($table, $options = []) {
        $columns = $options['columns'] ?? '*';
        if (is_array($columns)) {
            $columns = implode(', ', $columns);
        }
        
        $sql = "SELECT {$columns} FROM `{$table}`";
        $params = [];
        
        // WHERE clause
        if (!empty($options['where'])) {
            $whereClause = $this->buildWhereClause($options['where']);
            $sql .= " WHERE {$whereClause['clause']}";
            $params = array_merge($params, $whereClause['params']);
        }
        
        // JOIN clauses
        if (!empty($options['joins'])) {
            foreach ($options['joins'] as $join) {
                $sql .= " {$join['type']} JOIN `{$join['table']}` ON {$join['condition']}";
            }
        }
        
        // GROUP BY
        if (!empty($options['group_by'])) {
            $sql .= " GROUP BY " . (is_array($options['group_by']) ? implode(', ', $options['group_by']) : $options['group_by']);
        }
        
        // HAVING
        if (!empty($options['having'])) {
            $havingClause = $this->buildWhereClause($options['having']);
            $sql .= " HAVING {$havingClause['clause']}";
            $params = array_merge($params, $havingClause['params']);
        }
        
        // ORDER BY
        if (!empty($options['order_by'])) {
            $sql .= " ORDER BY " . (is_array($options['order_by']) ? implode(', ', $options['order_by']) : $options['order_by']);
        }
        
        // LIMIT and OFFSET
        if (!empty($options['limit'])) {
            $sql .= " LIMIT " . intval($options['limit']);
            if (!empty($options['offset'])) {
                $sql .= " OFFSET " . intval($options['offset']);
            }
        }
        
        $fetchMode = !empty($options['single']) ? 'row' : 'all';
        return $this->executeQuery($sql, $params, $fetchMode);
    }

    public function find($table, $id, $idColumn = 'id') {
        return $this->select($table, [
            'where' => [$idColumn => $id],
            'single' => true
        ]);
    }

    public function exists($table, $where) {
        $result = $this->select($table, [
            'columns' => '1',
            'where' => $where,
            'single' => true,
            'limit' => 1
        ]);
        return !empty($result);
    }

    public function count($table, $where = []) {
        $options = ['columns' => 'COUNT(*) as count', 'single' => true];
        if (!empty($where)) {
            $options['where'] = $where;
        }
        
        $result = $this->select($table, $options);
        return intval($result['count']);
    }

    // ==================== ADVANCED QUERY OPERATIONS ====================
    
    public function query($sql, $params = []) {
        return $this->executeQuery($sql, $params, 'all');
    }

    public function queryRow($sql, $params = []) {
        return $this->executeQuery($sql, $params, 'row');
    }

    public function queryValue($sql, $params = []) {
        return $this->executeQuery($sql, $params, 'column');
    }

    public function queryCount($sql, $params = []) {
        return $this->executeQuery($sql, $params, 'count');
    }

    public function explain($sql, $params = []) {
        $explainSql = "EXPLAIN " . $sql;
        return $this->executeQuery($explainSql, $params, 'all');
    }

    // ==================== QUERY BUILDER METHODS ====================
    
    public function selectBuilder($table) {
        return new QueryBuilder($this, $table);
    }

    // ==================== CACHE MANAGEMENT ====================
    
    public function enableCache($expiry = 3600) {
        $this->cacheEnabled = true;
        $this->cacheExpiry = $expiry;
    }

    public function disableCache() {
        $this->cacheEnabled = false;
        $this->queryCache = [];
    }

    public function clearCache($pattern = null) {
        if ($pattern) {
            foreach ($this->queryCache as $key => $value) {
                if (preg_match($pattern, $key)) {
                    unset($this->queryCache[$key]);
                }
            }
        } else {
            $this->queryCache = [];
        }
    }

    public function getCacheStats() {
        return [
            'cache_enabled' => $this->cacheEnabled,
            'cache_size' => count($this->queryCache),
            'cache_expiry' => $this->cacheExpiry,
            'memory_usage' => strlen(serialize($this->queryCache))
        ];
    }

    // ==================== TRANSACTION MANAGEMENT ====================
    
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

    public function savepoint($name) {
        $this->query("SAVEPOINT `{$name}`");
    }

    public function rollbackToSavepoint($name) {
        $this->query("ROLLBACK TO SAVEPOINT `{$name}`");
    }

    public function releaseSavepoint($name) {
        $this->query("RELEASE SAVEPOINT `{$name}`");
    }

    // ==================== SCHEMA OPERATIONS ====================
    
    public function createTable($tableName, $columns, $options = []) {
        $columnDefs = [];
        foreach ($columns as $name => $definition) {
            $columnDefs[] = "`{$name}` {$definition}";
        }
        
        $sql = "CREATE TABLE `{$tableName}` (" . implode(', ', $columnDefs);
        
        if (!empty($options['primary_key'])) {
            $sql .= ", PRIMARY KEY (`" . implode('`, `', (array)$options['primary_key']) . "`)";
        }
        
        if (!empty($options['indexes'])) {
            foreach ($options['indexes'] as $index) {
                $type = $index['type'] ?? 'INDEX';
                $name = $index['name'] ?? implode('_', $index['columns']);
                $columns = implode('`, `', $index['columns']);
                $sql .= ", {$type} `{$name}` (`{$columns}`)";
            }
        }
        
        if (!empty($options['foreign_keys'])) {
            foreach ($options['foreign_keys'] as $fk) {
                $sql .= ", FOREIGN KEY (`{$fk['column']}`) REFERENCES `{$fk['table']}`(`{$fk['reference_column']}`)";
                if (!empty($fk['on_delete'])) {
                    $sql .= " ON DELETE " . $fk['on_delete'];
                }
                if (!empty($fk['on_update'])) {
                    $sql .= " ON UPDATE " . $fk['on_update'];
                }
            }
        }
        
        $sql .= ")";
        
        if (!empty($options['engine'])) {
            $sql .= " ENGINE={$options['engine']}";
        }
        
        if (!empty($options['charset'])) {
            $sql .= " DEFAULT CHARSET={$options['charset']}";
        }
        
        if (!empty($options['comment'])) {
            $sql .= " COMMENT='{$options['comment']}'";
        }
        
        return $this->query($sql);
    }

    public function dropTable($tableName) {
        return $this->query("DROP TABLE IF EXISTS `{$tableName}`");
    }

    public function addColumn($tableName, $columnName, $definition, $after = null) {
        $sql = "ALTER TABLE `{$tableName}` ADD COLUMN `{$columnName}` {$definition}";
        if ($after) {
            $sql .= " AFTER `{$after}`";
        }
        return $this->query($sql);
    }

    public function modifyColumn($tableName, $columnName, $definition) {
        return $this->query("ALTER TABLE `{$tableName}` MODIFY COLUMN `{$columnName}` {$definition}");
    }

    public function dropColumn($tableName, $columnName) {
        return $this->query("ALTER TABLE `{$tableName}` DROP COLUMN `{$columnName}`");
    }

    public function addIndex($tableName, $indexName, $columns, $type = 'INDEX') {
        $columnStr = implode('`, `', (array)$columns);
        return $this->query("ALTER TABLE `{$tableName}` ADD {$type} `{$indexName}` (`{$columnStr}`)");
    }

    public function dropIndex($tableName, $indexName) {
        return $this->query("ALTER TABLE `{$tableName}` DROP INDEX `{$indexName}`");
    }

    // ==================== DATA MIGRATION AND SEEDING ====================
    
    public function seed($table, $data, $truncate = false) {
        if ($truncate) {
            $this->truncateTable($table);
        }
        
        return $this->insertBatch($table, $data, ['ignore' => true]);
    }

    public function migrate($fromTable, $toTable, $mapping = [], $where = []) {
        $sourceData = $this->select($fromTable, ['where' => $where]);
        
        if (empty($sourceData)) {
            return 0;
        }
        
        $migratedData = [];
        foreach ($sourceData as $row) {
            $newRow = [];
            foreach ($mapping as $sourceCol => $targetCol) {
                if (isset($row[$sourceCol])) {
                    $newRow[$targetCol] = $row[$sourceCol];
                }
            }
            if (!empty($newRow)) {
                $migratedData[] = $newRow;
            }
        }
        
        return $this->insertBatch($toTable, $migratedData);
    }

    // ==================== UTILITY FUNCTIONS ====================
    
    public function getLastInsertId() {
        return $this->lastInsertId;
    }

    public function getTableColumns($tableName) {
        return $this->query("DESCRIBE `{$tableName}`");
    }

    public function getTables() {
        return $this->query("SHOW TABLES");
    }

    public function getTableStatus($tableName = null) {
        $sql = "SHOW TABLE STATUS";
        if ($tableName) {
            $sql .= " LIKE '{$tableName}'";
        }
        return $this->query($sql);
    }

    public function truncateTable($tableName) {
        $this->clearCache(); // Clear cache when truncating
        return $this->query("TRUNCATE TABLE `{$tableName}`");
    }

    public function optimize($tableName = null) {
        if ($tableName) {
            return $this->query("OPTIMIZE TABLE `{$tableName}`");
        } else {
            $tables = $this->getTables();
            foreach ($tables as $table) {
                $tableName = array_values($table)[0];
                $this->query("OPTIMIZE TABLE `{$tableName}`");
            }
            return true;
        }
    }

    public function analyze($tableName) {
        return $this->query("ANALYZE TABLE `{$tableName}`");
    }

    public function checkTable($tableName) {
        return $this->query("CHECK TABLE `{$tableName}`");
    }

    public function repairTable($tableName) {
        return $this->query("REPAIR TABLE `{$tableName}`");
    }

    // ==================== PAGINATION ====================
    
    public function paginate($table, $page = 1, $perPage = 15, $options = []) {
        $offset = ($page - 1) * $perPage;
        
        // Get total count
        $countOptions = $options;
        unset($countOptions['order_by'], $countOptions['limit'], $countOptions['offset']);
        $total = $this->count($table, $countOptions['where'] ?? []);
        
        // Get data
        $options['limit'] = $perPage;
        $options['offset'] = $offset;
        $data = $this->select($table, $options);
        
        return [
            'data' => $data,
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => ceil($total / $perPage),
            'has_more' => $offset + $perPage < $total,
            'from' => $offset + 1,
            'to' => min($offset + $perPage, $total)
        ];
    }

    // ==================== SEARCH AND FILTER ====================
    
    public function search($table, $searchTerm, $columns, $options = []) {
        $whereClauses = [];
        $params = [];
        
        foreach ($columns as $column) {
            $whereClauses[] = "`{$column}` LIKE :search_{$column}";
            $params["search_{$column}"] = "%{$searchTerm}%";
        }
        
        $searchWhere = '(' . implode(' OR ', $whereClauses) . ')';
        
        if (!empty($options['where'])) {
            $existingWhere = $this->buildWhereClause($options['where']);
            $combinedWhere = "({$existingWhere['clause']}) AND {$searchWhere}";
            $params = array_merge($params, $existingWhere['params']);
        } else {
            $combinedWhere = $searchWhere;
        }
        
        $columns = $options['columns'] ?? '*';
        if (is_array($columns)) {
            $columns = implode(', ', $columns);
        }
        
        $sql = "SELECT {$columns} FROM `{$table}` WHERE {$combinedWhere}";
        
        if (!empty($options['order_by'])) {
            $sql .= " ORDER BY " . $options['order_by'];
        }
        
        if (!empty($options['limit'])) {
            $sql .= " LIMIT " . intval($options['limit']);
        }
        
        return $this->executeQuery($sql, $params, 'all');
    }

    // ==================== BACKUP AND RESTORE ====================
    
    public function backup($tables = [], $filePath = null) {
        if (empty($tables)) {
            $tables = array_column($this->getTables(), 'Tables_in_' . $this->dbname);
        }
        
        $output = "-- Database Backup\n";
        $output .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $output .= "-- Database: {$this->dbname}\n\n";
        $output .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";
        
        foreach ($tables as $table) {
            $output .= "-- Table: {$table}\n";
            $output .= "DROP TABLE IF EXISTS `{$table}`;\n";
            
            // Get CREATE TABLE statement
            $createTable = $this->queryRow("SHOW CREATE TABLE `{$table}`");
            $output .= $createTable['Create Table'] . ";\n\n";
            
            // Get data
            $data = $this->select($table);
            if (!empty($data)) {
                $columns = array_keys($data[0]);
                $columnStr = '`' . implode('`, `', $columns) . '`';
                
                $output .= "INSERT INTO `{$table}` ({$columnStr}) VALUES\n";
                $values = [];
                
                foreach ($data as $row) {
                    $rowValues = array_map(function($value) {
                        return $value === null ? 'NULL' : $this->pdo->quote($value);
                    }, array_values($row));
                    
                    $values[] = '(' . implode(', ', $rowValues) . ')';
                }
                
                $output .= implode(",\n", $values) . ";\n\n";
            }
        }
        
        $output .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        
        if ($filePath) {
            file_put_contents($filePath, $output);
            return true;
        }
        
        return $output;
    }

    // ==================== HELPER METHODS ====================
    
    private function prepare($sql) {
        try {
            return $this->pdo->prepare($sql);
        } catch (PDOException $e) {
            throw new Exception("Prepare failed: " . $e->getMessage() . "\nSQL: " . $sql);
        }
    }

    private function buildWhereClause($where) {
        if (is_string($where)) {
            return ['clause' => $where, 'params' => []];
        }
        
        $clauses = [];
        $params = [];
        $paramCounter = 0;
        
        foreach ($where as $key => $value) {
            if (is_numeric($key)) {
                // Raw condition
                $clauses[] = $value;
                continue;
            }
            
            if (is_array($value)) {
                if (isset($value['operator'])) {
                    $operator = strtoupper($value['operator']);
                    $paramKey = "param_{$paramCounter}";
                    
                    switch ($operator) {
                        case 'IN':
                            $placeholders = implode(',', array_fill(0, count($value['value']), '?'));
                            $clauses[] = "`{$key}` IN ({$placeholders})";
                            $params = array_merge($params, $value['value']);
                            break;
                        case 'NOT IN':
                            $placeholders = implode(',', array_fill(0, count($value['value']), '?'));
                            $clauses[] = "`{$key}` NOT IN ({$placeholders})";
                            $params = array_merge($params, $value['value']);
                            break;
                        case 'BETWEEN':
                            $clauses[] = "`{$key}` BETWEEN :{$paramKey}_1 AND :{$paramKey}_2";
                            $params["{$paramKey}_1"] = $value['value'][0];
                            $params["{$paramKey}_2"] = $value['value'][1];
                            break;
                        case 'LIKE':
                        case 'NOT LIKE':
                            $clauses[] = "`{$key}` {$operator} :{$paramKey}";
                            $params[$paramKey] = $value['value'];
                            break;
                        case 'IS NULL':
                            $clauses[] = "`{$key}` IS NULL";
                            break;
                        case 'IS NOT NULL':
                            $clauses[] = "`{$key}` IS NOT NULL";
                            break;
                        default:
                            $clauses[] = "`{$key}` {$operator} :{$paramKey}";
                            $params[$paramKey] = $value['value'];
                    }
                } else {
                    // IN condition
                    $placeholders = implode(',', array_fill(0, count($value), '?'));
                    $clauses[] = "`{$key}` IN ({$placeholders})";
                    $params = array_merge($params, $value);
                }
            } else {
                // Simple equality
                $paramKey = "param_{$paramCounter}";
                $clauses[] = "`{$key}` = :{$paramKey}";
                $params[$paramKey] = $value;
            }
            
            $paramCounter++;
        }
        
        return [
            'clause' => implode(' AND ', $clauses),
            'params' => $params
        ];
    }

    private function log($operation, $sql = null, $params = [], $executionTime = 0, $affectedRows = 0, $error = null) {
        if ($this->debugMode) {
            $this->queryLog[] = [
                'operation' => $operation,
                'sql' => $sql,
                'params' => $params,
                'execution_time' => $executionTime,
                'affected_rows' => $affectedRows,
                'error' => $error,
                'timestamp' => date('Y-m-d H:i:s'),
                'memory' => memory_get_usage(true)
            ];
        }
    }

    public function getQueryLog() {
        return $this->queryLog;
    }

    public function enableDebug() {
        $this->debugMode = true;
    }

    public function disableDebug() {
        $this->debugMode = false;
    }

    public function clearLog() {
        $this->queryLog = [];
    }

    public function exportQueryLog($format = 'array') {
        switch ($format) {
            case 'json':
                return json_encode($this->queryLog, JSON_PRETTY_PRINT);
            case 'csv':
                $csv = "Operation,SQL,Execution Time,Affected Rows,Timestamp\n";
                foreach ($this->queryLog as $log) {
                    $csv .= "\"{$log['operation']}\",\"{$log['sql']}\",\"{$log['execution_time']}\",\"{$log['affected_rows']}\",\"{$log['timestamp']}\"\n";
                }
                return $csv;
            default:
                return $this->queryLog;
        }
    }

    // ==================== CONNECTION HEALTH CHECK ====================
    
    public function ping() {
        try {
            $this->query("SELECT 1");
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function getConnectionInfo() {
        return [
            'host' => $this->host,
            'database' => $this->dbname,
            'charset' => $this->charset,
            'server_info' => $this->pdo->getAttribute(PDO::ATTR_SERVER_INFO),
            'server_version' => $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
            'connection_status' => $this->pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS)
        ];
    }
}

// Optional Query Builder Class for more advanced operations
class QueryBuilder {
    private $db;
    private $table;
    private $query = [];
    
    public function __construct($db, $table) {
        $this->db = $db;
        $this->table = $table;
        $this->query = [
            'columns' => '*',
            'joins' => [],
            'where' => [],
            'group_by' => null,
            'having' => [],
            'order_by' => null,
            'limit' => null,
            'offset' => null
        ];
    }
    
    public function select($columns) {
        $this->query['columns'] = is_array($columns) ? implode(', ', $columns) : $columns;
        return $this;
    }
    
    public function join($table, $condition, $type = 'INNER') {
        $this->query['joins'][] = [
            'table' => $table,
            'condition' => $condition,
            'type' => $type
        ];
        return $this;
    }
    
    public function where($column, $operator, $value = null) {
        if ($value === null) {
            $value = $operator;
            $operator = '=';
        }
        
        $this->query['where'][$column] = [
            'operator' => $operator,
            'value' => $value
        ];
        return $this;
    }
    
    public function whereIn($column, $values) {
        $this->query['where'][$column] = [
            'operator' => 'IN',
            'value' => $values
        ];
        return $this;
    }
    
    public function orderBy($column, $direction = 'ASC') {
        $this->query['order_by'] = "{$column} {$direction}";
        return $this;
    }
    
    public function limit($limit, $offset = null) {
        $this->query['limit'] = $limit;
        if ($offset !== null) {
            $this->query['offset'] = $offset;
        }
        return $this;
    }
    
    public function get() {
        return $this->db->select($this->table, $this->query);
    }
    
    public function first() {
        $this->query['single'] = true;
        $this->query['limit'] = 1;
        return $this->db->select($this->table, $this->query);
    }
    
    public function count() {
        $this->query['columns'] = 'COUNT(*) as count';
        $this->query['single'] = true;
        $result = $this->db->select($this->table, $this->query);
        return intval($result['count']);
    }
}
