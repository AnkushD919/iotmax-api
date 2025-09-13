<?php

class Customer {
    private Database $db;
    private $table = 'adm_customer';

    public function __construct(Database $db) {
        $this->db = $db;
    }

    private function logMessage(string $message): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] " . $message . PHP_EOL;
        file_put_contents('C:/Users/ankus/code/iotmax-api/iotmax-api.log', $logEntry, FILE_APPEND);
    }

    /**
     * Gets a paginated list of customers, with search and sorting, for DataTables.
     *
     * @param array $params Parameters for pagination, sorting, and searching.
     * @return array An array containing the data, total records, and filtered records count.
     */
    public function getCustomersPaginated($params = []) {
        $this->logMessage("--- Starting getCustomersPaginated ---");
        $this->logMessage("Params: " . json_encode($params));

        $limit = $params['limit'] ?? 10;
        $offset = $params['offset'] ?? 0;
        $sort_by = $params['sort_by'] ?? 'c.CreateDate';
        $sort_order = $params['sort_order'] ?? 'DESC';
        $search_query = $params['search_query'] ?? '';

        // Base query and where clause for unfiltered total
        $baseWhere = "FROM {$this->table} c LEFT JOIN adm_account a ON c.id = a.CustomerId WHERE a.category = 'Customer' AND c.status = 'active' AND a.status = 'active'";

        // Get total records (unfiltered)
        $totalQuery = "SELECT COUNT(c.id) as total " . $baseWhere;
        $this->logMessage("Total Query: {$totalQuery}");
        $this->db->execute($totalQuery);
        $totalRow = $this->db->find();
        $totalRecords = $totalRow ? $totalRow['total'] : 0;
        $this->logMessage("Total Records: {$totalRecords}");

        // Add search conditions for filtering
        $whereClause = $baseWhere;
        $queryParams = [];
        if (!empty($search_query)) {
            $searchTerm = '%' . $search_query . '%';
            $search_columns = ['c.CustomerName', 'c.ContactNo', 'c.Email', 'c.City', 'c.State', 'c.Address', 'c.Pincode', 'c.Country'];
            $search_clauses = [];
            foreach ($search_columns as $col) {
                $search_clauses[] = "{$col} LIKE ?";
                $queryParams[] = $searchTerm;
            }
            $whereClause .= " AND (" . implode(' OR ', $search_clauses) . ")";
        }

        // Get filtered records count
        $countQuery = "SELECT COUNT(c.id) as total " . $whereClause;
        $this->logMessage("Count Query: {$countQuery}");
        $this->logMessage("Count Params: " . json_encode($queryParams));
        $this->db->execute($countQuery, $queryParams);
        $filteredRow = $this->db->find();
        $filteredRecords = $filteredRow ? $filteredRow['total'] : 0;
        $this->logMessage("Filtered Records: {$filteredRecords}");

        // Get the paginated data
        $dataQuery = "SELECT c.id, a.id as accountId, c.CustomerName, c.ContactNo, c.Email, c.Timezone, c.CreateDate, c.LastUpdated " . $whereClause;
        $dataQuery .= " ORDER BY {$sort_by} {$sort_order}";
        $dataQuery .= " LIMIT {$offset}, {$limit}";
        
        $this->logMessage("Data Query: {$dataQuery}");
        $this->db->execute($dataQuery, $queryParams);
        $data = $this->db->findAll();

        if (empty($data)) {
            $this->logMessage("--- Finished getCustomersPaginated (No data found) ---");
            return [
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => []
            ];
        }

        // Fetch ACLs for all returned customers in a single query
        $accountIds = array_column($data, 'accountId');
        $this->logMessage("Fetching ACLs for account IDs: " . json_encode($accountIds));

        $aclData = $this->db->select('acl_permissions ap', [
            'columns' => 'ap.account_id, am.module_key, ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => [
                'ap.account_id' => ['IN' => $accountIds]
            ]
        ]);

        $this->logMessage("ACL data fetched successfully. Raw data: " . json_encode($aclData));

        // Map ACLs to account IDs for easy lookup
        $aclsByAccountId = [];
        foreach ($aclData as $aclItem) {
            $aclsByAccountId[$aclItem['account_id']][$aclItem['module_key']] = $aclItem['permission_level'];
        }

        // Attach ACLs to each customer
        foreach ($data as &$customer) {
            $customer['acl'] = $aclsByAccountId[$customer['accountId']] ?? [];
        }
        unset($customer);

        $this->logMessage("--- Finished getCustomersPaginated (Successfully retrieved data) ---");
        return [
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data
        ];
    }

    public function getCustomerById($id) {
        $customerData = $this->db->select($this->table . ' c', [
            'columns' => 'c.id, a.id as accountId, c.CustomerName, c.ContactNo, c.Email, c.status, c.City, c.State, c.Address, c.Pincode, c.Country, c.Timezone, c.CreateDate, c.LastUpdated',
            'joins' => [
                ['type' => 'LEFT JOIN', 'table' => 'adm_account a', 'on' => 'c.id = a.CustomerId']
            ],
            'where' => [
                'c.id' => $id,
                'a.category' => 'Customer',
                'c.status' => 'active',
                'a.status' => 'active'
            ],
            'single' => true
        ]);

        if (!$customerData) {
            return false;
        }

        // Fetch ACL data for the customer's account
        $accountId = $customerData['accountId'];
        $aclData = $this->db->select('acl_permissions ap', [
            'columns' => 'am.module_key, ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => ['ap.account_id' => $accountId]
        ]);

        $formattedAcl = [];
        foreach ($aclData as $aclItem) {
            $formattedAcl[$aclItem['module_key']] = $aclItem['permission_level'];
        }
        $customerData['acl'] = $formattedAcl;
        
        return $customerData;
    }

    public function createCustomerWithAccount($data) {
        try {
            return $this->db->transaction(function($db) use ($data) {
                // 1. Check if username or email already exists
                $db->execute(
                    "SELECT 1 FROM adm_account WHERE Username = :username OR Email = :email LIMIT 1",
                    ['username' => $data['username'], 'email' => $data['Email']]
                );
                if ($db->find()) {
                    return ['success' => false, 'message' => 'A user with that username or email already exists.'];
                }

                // 2. Generate a random password
                $generatedPassword = bin2hex(random_bytes(4)); // 8-character random hex string

                // 3. Create the customer record
                $customerData = [
                    'CustomerName' => htmlspecialchars(strip_tags($data['CustomerName'])),
                    'ContactNo' => htmlspecialchars(strip_tags($data['ContactNo'])),
                    'Email' => htmlspecialchars(strip_tags($data['Email'])),
                    'City' => htmlspecialchars(strip_tags($data['City'] ?? '')),
                    'State' => htmlspecialchars(strip_tags($data['State'] ?? '')),
                    'Address' => htmlspecialchars(strip_tags($data['Address'] ?? '')),
                    'Pincode' => htmlspecialchars(strip_tags($data['Pincode'] ?? '')),
                    'Country' => htmlspecialchars(strip_tags($data['Country'] ?? '')),
                    'Timezone' => htmlspecialchars(strip_tags($data['timezone'] ?? 'UTC')),
                    'CreateDate' => date('Y-m-d H:i:s'),
                    'LastUpdated' => date('Y-m-d H:i:s')
                ];
                $customerId = $db->insert('adm_customer', $customerData);
                if (!$customerId) {
                    throw new Exception('Failed to create the customer profile.');
                }

                // 4. Create the associated account for the customer
                $accountData = [
                    'CustomerId' => $customerId,
                    'Username' => $data['username'],
                    'Password' => hash('sha512', $generatedPassword), // Use the random password
                    'DisplayName' => $data['CustomerName'],
                    'Email' => $data['Email'],
                    'category' => 'Customer',
                    'status' => 'active',
                    'force_password_change' => 1, // Force password change on first login
                    'CreateDate' => date('Y-m-d H:i:s')
                ];
                $accountId = $db->insert('adm_account', $accountData);
                if (!$accountId) {
                    throw new Exception('Failed to create the user account.');
                }

                // Return success and the plain-text password for emailing
                return ['success' => true, 'generatedPassword' => $generatedPassword, 'customerId' => $customerId];
            });
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function updateCustomer($id, $data) {
            return $this->db->transaction(function($db) use ($id, $data) {
                // 1. Check for duplicate Email or ContactNo, excluding the current customer
                $checkParams = ['id' => $id];
                $checkClauses = ['id != :id'];
                $orClauses = [];

                if (!empty($data['Email'])) {
                    $orClauses[] = 'Email = :email';
                    $checkParams['email'] = $data['Email'];
                }
                if (!empty($data['ContactNo'])) {
                    $orClauses[] = 'ContactNo = :contact_no';
                    $checkParams['contact_no'] = $data['ContactNo'];
                }

                if (!empty($orClauses)) {
                    $checkClauses[] = '(' . implode(' OR ', $orClauses) . ')';
                    $sql = "SELECT 1 FROM {$this->table} WHERE " . implode(' AND ', $checkClauses) . " LIMIT 1";
                    $db->execute($sql, $checkParams);
                    if ($db->find()) {
                        return ['success' => false, 'message' => 'The provided email or contact number is already in use by another customer.'];
                    }
                }

                // 2. Prepare data for adm_customer update
                $customerData = [];
                $allowedCustomerFields = ['CustomerName', 'ContactNo', 'Email', 'City', 'State', 'Address', 'Pincode', 'Country'];
                foreach ($allowedCustomerFields as $field) {
                    if (isset($data[$field])) {
                        $customerData[$field] = htmlspecialchars(strip_tags($data[$field]));
                    }
                }

                // Handle timezone separately to fix the case-sensitivity issue
                if (isset($data['timezone'])) {
                    $customerData['Timezone'] = htmlspecialchars(strip_tags($data['timezone']));
                }

                if (empty($customerData)) {
                    return ['success' => true, 'message' => 'No data provided to update.'];
                }
                $customerData['LastUpdated'] = date('Y-m-d H:i:s');

                // 3. Update adm_customer
                $db->update($this->table, $customerData, ['id' => $id]);

                // 4. Prepare and execute adm_account update if necessary
                $accountData = [];
                if (isset($customerData['CustomerName'])) {
                    $accountData['DisplayName'] = $customerData['CustomerName'];
                }
                if (isset($customerData['Email'])) {
                    $accountData['Email'] = $customerData['Email'];
                }

                if (!empty($accountData)) {
                    $account = $db->select('adm_account', ['where' => ['CustomerId' => $id, 'category' => 'Customer'], 'single' => true]);
                    if ($account) {
                        $db->update('adm_account', $accountData, ['id' => $account['id']]);
                    }
                }

                return ['success' => true, 'message' => 'Customer updated successfully.'];
            });
        
    }

    public function getPrimaryAccountId($customerId) {
        $account = $this->db->select('adm_account', [
            'columns' => 'id',
            'where' => [
                'CustomerId' => $customerId,
                'category' => 'Customer'
            ],
            'single' => true
        ]);
        return $account['id'] ?? null;
    }

    public function deleteCustomer($id) {
        // 1. Mark customer as pending deletion
        $updateResult = $this->db->update($this->table, [
            'status' => 'pending_deletion',
            'LastUpdated' => date('Y-m-d H:i:s')
        ], ['id' => $id]);

        if ($updateResult) {
            // 2. Trigger background script for hard deletion
            $phpPath = 'php'; // Adjust if PHP executable is not in PATH
            $scriptPath = escapeshellarg(dirname(__DIR__) . '/cli/delete_customer_data.php');
            $customerIdArg = escapeshellarg($id);
            
            // Run in background: `php /path/to/script.php customer_id > /dev/null 2>&1 &`
            $command = "{$phpPath} {$scriptPath} {$customerIdArg} > /dev/null 2>&1 &";
            
            exec($command);
            return true;
        }
        return false;
    }

    public function updateCustomerPermissions($accountId, $permissions) {
        try {
            return $this->db->transaction(function($db) use ($accountId, $permissions) {
                $moduleKeys = array_keys($permissions);
                if (empty($moduleKeys)) {
                    // If no permissions are provided, just delete all existing ones.
                    $db->delete('acl_permissions', ['account_id' => $accountId]);
                    return ['success' => true, 'message' => 'All permissions have been removed for the account.'];
                }

                // 1. Get existing module IDs and identify missing ones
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
                            'module_name' => ucwords(str_replace('_', ' ', $key)) // Assuming module_name is required
                        ];
                    }
                }

                // 2. Insert missing modules into acl_modules
                if (!empty($modulesToInsert)) {
                    $db->insertBatch('acl_modules', $modulesToInsert);
                    // Re-fetch all modules to get IDs for newly inserted ones
                    $allModules = $db->select('acl_modules', [
                        'columns' => 'id, module_key',
                        'where' => ['module_key' => ['IN' => $moduleKeys]]
                    ]);
                    $moduleIdMap = array_column($allModules, 'id', 'module_key');
                }

                // 3. Delete all existing permissions for this account
                $db->delete('acl_permissions', ['account_id' => $accountId]);

                // 4. Validate and insert the new permissions
                $permissionsToInsert = [];
                foreach ($permissions as $moduleKey => $permissionLevel) {
                    // Validate the permission level is a valid integer (0-4)
                    if (!is_int($permissionLevel) || $permissionLevel < 0 || $permissionLevel > 4) {
                        continue; // Skip invalid permission levels
                    }

                    // Skip if the module key from the request is not a valid module.
                    if (!isset($moduleIdMap[$moduleKey])) {
                        continue;
                    }

                    $permissionsToInsert[] = [
                        'account_id' => $accountId,
                        'module_id' => $moduleIdMap[$moduleKey],
                        'permission_level' => $permissionLevel // Store the integer value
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