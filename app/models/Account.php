<?php
require_once __DIR__ . '/../helpers/TimeZoneHelper.php';

class Account {
    private Database $db;
    private $table = 'adm_account';

    public function __construct(Database $db) {
        $this->db = $db;
    }

    private function logMessage(string $message): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] " . $message . PHP_EOL;
        file_put_contents('C:/Users/ankus/code/iotmax-api/iotmax-api.log', $logEntry, FILE_APPEND);
    }

    public function getAccountsPaginated($params = []) {
        $limit = $params['limit'] ?? 10;
        $offset = $params['offset'] ?? 0;
        $sort_by = $params['sort_by'] ?? 'CreateDate';
        $sort_order = $params['sort_order'] ?? 'DESC';
        $search_query = $params['search_query'] ?? '';
        $userType = $params['userType'] ?? null;
        $customerId = $params['customerId'] ?? null;
        $timezone = $params['timezone'] ?? 'UTC';

        $baseWhere = "FROM {$this->table} WHERE category NOT IN ('SuperAdmin', 'Customer') AND status != 'deleted'";

        if ($userType === 'Customer' && $customerId) {
            $baseWhere .= " AND CustomerId = " . intval($customerId);
        }

        $totalQuery = "SELECT COUNT(id) as total " . $baseWhere;
        $this->db->execute($totalQuery);
        $totalRow = $this->db->find();
        $totalRecords = $totalRow ? $totalRow['total'] : 0;

        $whereClause = $baseWhere;
        $queryParams = [];
        if (!empty($search_query)) {
            $searchTerm = '%' . $search_query . '%';
            $search_columns = ['Username', 'DisplayName', 'Email'];
            $search_clauses = [];
            foreach ($search_columns as $col) {
                $search_clauses[] = "{$col} LIKE ?";
                $queryParams[] = $searchTerm;
            }
            $whereClause .= " AND (" . implode(' OR ', $search_clauses) . ")";
        }

        $countQuery = "SELECT COUNT(id) as total " . $whereClause;
        $this->db->execute($countQuery, $queryParams);
        $filteredRow = $this->db->find();
        $filteredRecords = $filteredRow ? $filteredRow['total'] : 0;

        $dataQuery = "SELECT id, CustomerId, Username, DisplayName, Email, category, status, CreateDate, LastUpdated " . $whereClause;
        $dataQuery .= " ORDER BY {$sort_by} {$sort_order}";
        $dataQuery .= " LIMIT {$offset}, {$limit}";
        
        $this->db->execute($dataQuery, $queryParams);
        $data = $this->db->findAll();

        if (empty($data)) {
            return [
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => []
            ];
        }

        foreach ($data as &$row) {
            $row['CreateDate'] = TimeZoneHelper::convertToTimezone($row['CreateDate'], $timezone);
            $row['LastUpdated'] = TimeZoneHelper::convertToTimezone($row['LastUpdated'], $timezone);
        }

        $accountIds = array_column($data, 'id');
        $aclData = $this->db->select('acl_permissions ap', [
            'columns' => 'ap.account_id, am.module_key, ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => [
                'ap.account_id' => ['IN' => $accountIds]
            ]
        ]);

        $aclsByAccountId = [];
        foreach ($aclData as $aclItem) {
            $aclsByAccountId[$aclItem['account_id']][$aclItem['module_key']] = $aclItem['permission_level'];
        }

        foreach ($data as &$account) {
            $account['acl'] = $aclsByAccountId[$account['id']] ?? [];
        }
        unset($account);

        return [
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data
        ];
    }

    public function getAccountById($id, $timezone = 'UTC') {
        $accountData = $this->db->select($this->table, [
            'where' => ['id' => $id],
            'single' => true
        ]);

        if (!$accountData) {
            return false;
        }

        $accountData['CreateDate'] = TimeZoneHelper::convertToTimezone($accountData['CreateDate'], $timezone);
        $accountData['LastUpdated'] = TimeZoneHelper::convertToTimezone($accountData['LastUpdated'], $timezone);

        $aclData = $this->db->select('acl_permissions ap', [
            'columns' => 'am.module_key, ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => ['ap.account_id' => $id]
        ]);

        $formattedAcl = [];
        foreach ($aclData as $aclItem) {
            $formattedAcl[$aclItem['module_key']] = $aclItem['permission_level'];
        }
        $accountData['acl'] = $formattedAcl;
        
        return $accountData;
    }

    public function createAccount($data) {
        // Basic validation for user input
        $requiredFields = ['Username', 'Email', 'DisplayName', 'EnableTwoWayAuth', 'MobileNo', 'CustomerId'];
        foreach ($requiredFields as $field) {
            if (!isset($data[$field])) {
                return ['success' => false, 'message' => "The {$field} field is required."];
            }
        }

        if (!is_bool($data['EnableTwoWayAuth']) && !in_array($data['EnableTwoWayAuth'], [0, 1, '0', '1'], true)) {
            return ['success' => false, 'message' => 'The EnableTwoWayAuth field must be a boolean (true/false) or a 0/1 value.'];
        }

        // Check for duplicate username or email
        $existing = $this->db->select($this->table, [
            'where' => ['Username' => $data['Username']],
            'single' => true
        ]);
        if ($existing) {
            return ['success' => false, 'message' => 'Username already exists.'];
        }

        $existing = $this->db->select($this->table, [
            'where' => ['Email' => $data['Email']],
            'single' => true
        ]);
        if ($existing) {
            return ['success' => false, 'message' => 'Email already exists.'];
        }

        $existing = $this->db->select($this->table, [
            'where' => ['MobileNumber' => $data['MobileNo']],
            'single' => true
        ]);
        if ($existing) {
            return ['success' => false, 'message' => 'MobileNo already exists.'];
        }

        // Prepare data for database insertion, only including existing columns
        $generatedPassword = bin2hex(random_bytes(4));
        $dbData = [
            'Username' => $data['Username'],
            'Email' => $data['Email'],
            'DisplayName' => $data['DisplayName'],
            'MobileNumber' => $data['MobileNo'],
            'Password' => hash('sha512', $generatedPassword),
            'CreateDate' => date('Y-m-d H:i:s'),
            'force_password_change' => 1,
            'isAdmin' => 1,
            'category' => "Admin",
            'status' => 'active',
            'CustomerId' => $data['CustomerId']
        ];

        if (isset($data['category'])) {
            $dbData['category'] = $data['category'];
        }
        if (isset($data['isAdmin'])) {
            $dbData['isAdmin'] = $data['isAdmin'];
        }

        $accountId = $this->db->insert($this->table, $dbData);

        if ($accountId) {
            return ['success' => true, 'accountId' => $accountId, 'generatedPassword' => $generatedPassword];
        } else {
            return ['success' => false, 'message' => 'Failed to create account.'];
        }
    }

    public function updateAccount($id, $data) {
        // Check if the account exists
        $account = $this->getAccountById($id);
        if (!$account) {
            return ['success' => false, 'message' => 'Account not found.'];
        }

        // Check for duplicate Email or Username, excluding the current account
        if (!empty($data['Username'])) {
            $existing = $this->db->select($this->table, [
                'where' => [
                    'Username' => $data['Username'],
                    'id' => ['!=' => $id]
                ],
                'single' => true
            ]);
            $this->logMessage("Duplicate Username Check: " . json_encode($this->db->getLastQuery()) . " Result: " . json_encode($existing));
            if ($existing) {
                return ['success' => false, 'message' => 'The provided username is already in use by another account.'];
            }
        }
        if (!empty($data['Email'])) {
            $existing = $this->db->select($this->table, [
                'where' => [
                    'Email' => $data['Email'],
                    'id' => ['!=' => $id]
                ],
                'single' => true
            ]);
            $this->logMessage("Duplicate Email Check: " . json_encode($this->db->getLastQuery()) . " Result: " . json_encode($existing));
            if ($existing) {
                return ['success' => false, 'message' => 'The provided email is already in use by another account.'];
            }
        }

        if (!empty($data['MobileNo'])) {
            $existing = $this->db->select($this->table, [
                'where' => [
                    'MobileNumber' => $data['MobileNo'],
                    'id' => ['!=' => $id]
                ],
                'single' => true
            ]);
            $this->logMessage("Duplicate Mobile Number Check: " . json_encode($this->db->getLastQuery()) . " Result: " . json_encode($existing));
            if ($existing) {
                return ['success' => false, 'message' => 'The provided mobile number is already in use by another account.'];
            }
        }

        $allowedDbFields = ['Username', 'Email', 'DisplayName','category', 'status', 'isAdmin', 'MobileNo'];
        $dbData = [];

        foreach ($allowedDbFields as $field) {
            if (isset($data[$field])) {
                $dbData[$field] = $data[$field];
            }
        }

        if (empty($dbData)) {
            return ['success' => true, 'message' => 'No data provided to update.'];
        }

        $dbData['LastUpdated'] = date('Y-m-d H:i:s');

        $result = $this->db->update($this->table, $dbData, ['id' => $id]);

        if ($result) {
            return ['success' => true, 'message' => 'Account updated successfully.'];
        } else {
            return ['success' => false, 'message' => 'Failed to update account.'];
        }
    }

    public function deleteAccount($id) {
        $data = [
            'status' => 'deleted',
            'LastUpdated' => date('Y-m-d H:i:s')
        ];
        $result = $this->db->update($this->table, $data, ['id' => $id]);

        if ($result) {
            return ['success' => true, 'message' => 'Account marked as deleted successfully.'];
        } else {
            return ['success' => false, 'message' => 'Failed to mark account as deleted.'];
        }
    }

    public function updateAccountPermissions($accountId, $permissions) {
        try {
            return $this->db->transaction(function($db) use ($accountId, $permissions) {
                $moduleKeys = array_keys($permissions);
                if (empty($moduleKeys)) {
                    $db->delete('acl_permissions', ['account_id' => $accountId]);
                    return ['success' => true, 'message' => 'All permissions have been removed for the account.'];
                }

                $existingModules = $db->select('acl_modules', [
                    'columns' => 'id, module_key',
                    'where' => ['module_key' => ['IN' => $moduleKeys]]
                ]);
                $moduleIdMap = array_column($existingModules, 'id', 'module_key');
                $existingModuleKeys = array_column($existingModules, 'module_key');

                $modulesToInsert = [];
                foreach ($moduleKeys as $key) {
                    if (!in_array($key, $existingModuleKeys)) {
                        $modulesToInsert[] = [
                            'module_key' => $key,
                            'module_name' => ucwords(str_replace('_', ' ', $key))
                        ];
                    }
                }

                if (!empty($modulesToInsert)) {
                    $db->insertBatch('acl_modules', $modulesToInsert);
                    $allModules = $db->select('acl_modules', [
                        'columns' => 'id, module_key',
                        'where' => ['module_key' => ['IN' => $moduleKeys]]
                    ]);
                    $moduleIdMap = array_column($allModules, 'id', 'module_key');
                }

                $db->delete('acl_permissions', ['account_id' => $accountId]);

                $permissionsToInsert = [];
                foreach ($permissions as $moduleKey => $permissionLevel) {
                    if (!is_int($permissionLevel) || $permissionLevel < 0 || $permissionLevel > 4) {
                        continue;
                    }

                    if (!isset($moduleIdMap[$moduleKey])) {
                        continue;
                    }

                    $permissionsToInsert[] = [
                        'account_id' => $accountId,
                        'module_id' => $moduleIdMap[$moduleKey],
                        'permission_level' => $permissionLevel
                    ];
                }

                if (!empty($permissionsToInsert)) {
                    $db->insertBatch('acl_permissions', $permissionsToInsert);
                }

                return ['success' => true, 'message' => 'ACL permissions updated successfully.'];
            });
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}