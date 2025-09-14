<?php

class AccountController {
    private $account;
    private $aclModel;
    private $auditLogModel;
    private Database $db;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->account = new Account($this->db);
        $this->aclModel = new Acl($this->db);
        $this->auditLogModel = new AuditLog($this->db);
    }

    private function getIpAddress(): string {
        return $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    }

    private function logChange(string $action, string $description, ?int $accountId = null): void {
        $token = AuthMiddleware::getDecodedToken();
        if (!$token || !isset($token->data->accountId)) return;

        $logData = [
            'AccountName' => $token->data->displayName ?? 'N/A',
            'IpAddress'   => $this->getIpAddress(),
            'Action'      => $action,
            'Description' => $description,
            'CustomerId'  => $token->data->customerId ?? null,
            'AccountId'   => $token->data->accountId,
            'AccountType' => $token->data->userType ?? 'N/A'
        ];
        $this->auditLogModel->logDbChange($logData);
    }

    private function sendResponse($statusCode, $data) {
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode($data);
    }

    public function getAll() {
        $token = AuthMiddleware::getDecodedToken();
        $userType = $token->data->userType ?? null;
        $customerId = $token->data->customerId ?? null;

        // DataTables parameters
        $draw = isset($_GET['draw']) ? intval($_GET['draw']) : 1;
        $start = isset($_GET['start']) ? intval($_GET['start']) : 0;
        $length = isset($_GET['length']) ? intval($_GET['length']) : 10;
        $search_value = isset($_GET['search']['value']) ? $_GET['search']['value'] : '';

        // Ordering
        $order_column_index = isset($_GET['order'][0]['column']) ? intval($_GET['order'][0]['column']) : 0;
        $order_dir = isset($_GET['order'][0]['dir']) ? $_GET['order'][0]['dir'] : 'desc';
        $columns = isset($_GET['columns']) ? $_GET['columns'] : [];

        $sort_by = 'CreateDate'; // Default sort column
        if (isset($columns[$order_column_index]['data'])) {
            $dt_column_name = $columns[$order_column_index]['data'];
            $column_map = [
                'id' => 'id',
                'Username' => 'Username',
                'DisplayName' => 'DisplayName',
                'Email' => 'Email',
                'category' => 'category',
                'CreateDate' => 'CreateDate',
                'LastUpdated' => 'LastUpdated'
            ];
            if (isset($column_map[$dt_column_name])) {
                $sort_by = $column_map[$dt_column_name];
            }
        }

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $params = [
            'limit' => $length,
            'offset' => $start,
            'sort_by' => $sort_by,
            'sort_order' => $order_dir,
            'search_query' => $search_value,
            'userType' => $userType,
            'customerId' => $customerId,
            'timezone' => $timezone
        ];

        $result = $this->account->getAccountsPaginated($params);

        // DataTables response format
        $response = [
            "draw" => $draw,
            "recordsTotal" => $result['recordsTotal'],
            "recordsFiltered" => $result['recordsFiltered'],
            "data" => $result['data']
        ];

        $this->sendResponse(200, $response);
    }

    public function getById($id) {
        $token = AuthMiddleware::getDecodedToken();
        $customerId = $token->data->customerId ?? null;

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $account = $this->account->getAccountById($id, $timezone);
        if ($account) {
            $this->sendResponse(200, ["status" => "success", "data" => $account]);
        } else {
            $this->sendResponse(404, ["status" => "error", "message" => "Account not found."]);
        }
    }

    public function create() {
        $data = json_decode(file_get_contents("php://input"), true);
        $token = AuthMiddleware::getDecodedToken();

        // If the user is a customer, automatically assign their CustomerId
        if (isset($token->data->userType) && $token->data->userType === 'Customer') {
            $data['CustomerId'] = $token->data->customerId;
        }

        $result = $this->account->createAccount($data);

        if ($result['success']) {
            // Send the welcome email with the random password
            $email_body = "<h1>Welcome, {$data['DisplayName']}!</h1>"
                        . "<p>An account has been created for you.</p>"
                        . "<p>Your username is: <b>{$data['Username']}</b></p>"
                        . "<p>Your temporary password is: <b>{$result['generatedPassword']}</b></p>"
                        . "<p>You will be required to change this password upon your first login.</p>";
            
            Mailer::send($data['Email'], 'Your New Account at IoTMax', $email_body);

            $customerModel = new Customer($this->db);
            $customer = $customerModel->getCustomerById($data['CustomerId']);
            $customerName = $customer['CustomerName'] ?? 'Unknown Customer';

            $logDescription = "New account '{$data['Username']}' created for Customer: {$customerName}.";
            $this->logChange('Account Created', $logDescription, $result['accountId']);
            $this->sendResponse(201, ["status" => "success", "message" => "Account created successfully. A temporary password has been sent to their email.", "accountId" => $result['accountId']]);
        } else {
            $this->sendResponse(400, ["status" => "error", "message" => $result['message']]);
        }
    }

    public function update($id) {
        $token = AuthMiddleware::getDecodedToken();
        $userType = $token->data->userType ?? null;
        $userCustomerId = $token->data->customerId ?? null;
        $updaterDisplayName = $token->data->displayName ?? 'Unknown User';

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($userCustomerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $accountToUpdate = $this->account->getAccountById($id, $timezone);
        if (!$accountToUpdate) {
            $this->sendResponse(404, ["status" => "error", "message" => "Account not found."]);
            return;
        }

        if ($userType === 'Customer' && $accountToUpdate['CustomerId'] !== $userCustomerId) {
            $this->sendResponse(403, ["status" => "error", "message" => "You do not have permission to update this account."]);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        if (empty($data)) {
            $this->sendResponse(200, ["status" => "error", "message" => "No data provided for update."]);
            return;
        }

        if (isset($data['Email']) && !filter_var($data['Email'], FILTER_VALIDATE_EMAIL)) {
            $errors['Email'] = 'The Email field must be a valid email address.';
        }

        if (isset($data['EnableTwoWayAuth']) && !is_bool($data['EnableTwoWayAuth']) && !in_array($data['EnableTwoWayAuth'], [0, 1, '0', '1'], true)) {
            $errors['EnableTwoWayAuth'] = 'The EnableTwoWayAuth field must be a boolean (true/false) or a 0/1 value.';
        }

        if (!empty($errors)) {
            $this->sendResponse(200, ["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        $oldAccountData = $this->account->getAccountById($id, $timezone);
        $result = $this->account->updateAccount($id, $data);

        if ($result['success']) {
            $changes = [];
            if ($oldAccountData) {
                foreach ($data as $key => $value) {
                    if (isset($oldAccountData[$key]) && $oldAccountData[$key] !== $value) {
                        $changes[] = "{$key} from '{$oldAccountData[$key]}' to '{$value}'";
                    }
                }
            }

            $customer = $customerModel->getCustomerById($accountToUpdate['CustomerId']);
            $customerName = $customer['CustomerName'] ?? 'Unknown Customer';

            $description = "User '{$updaterDisplayName}' updated account '{$oldAccountData['Username']}' for customer '{$customerName}'.";
            if (!empty($changes)) {
                $description .= " Changes: " . implode(", ", $changes);
            } else {
                $description .= " No changes detected.";
            }

            $this->logChange('Account Updated', $description, $id);
            $this->sendResponse(200, ["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(400, ["status" => "error", "message" => $result['message']]);
        }
    }

    public function delete($id) {
        $token = AuthMiddleware::getDecodedToken();
        $customerId = $token->data->customerId ?? null;

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $account = $this->account->getAccountById($id, $timezone);
        $accountUsername = $account['Username'] ?? 'Unknown';
        $result = $this->account->deleteAccount($id);

        if ($result['success']) {
            $this->logChange('Account Marked for Deletion', "Account '{$accountUsername}' (ID: {$id}) has been marked as deleted.", $id);
            $this->sendResponse(200, ["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(400, ["status" => "error", "message" => $result['message']]);
        }
    }

    public function updatePermissions($id) {
        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        $token = AuthMiddleware::getDecodedToken();
        $customerId = $token->data->customerId ?? null;

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $accountToUpdate = $this->account->getAccountById($id, $timezone);
        if (!$accountToUpdate) {
            $this->sendResponse(404, ["status" => "error", "message" => "Account not found."]);
            return;
        }

        $oldPermissions = $accountToUpdate['acl'] ?? [];
        $accountUsername = $accountToUpdate['Username'] ?? 'Unknown Account';
        $customer = $customerModel->getCustomerById($accountToUpdate['CustomerId']);
        $customerName = $customer['CustomerName'] ?? 'Unknown Customer';

        if (!isset($data['permissions']) || !is_array($data['permissions'])) {
            $errors['permissions'] = 'The permissions field must be a valid object of module-key/permission-level pairs.';
        } else {
            $allModuleKeys = $this->aclModel->getAllModuleKeys();
            $submittedKeys = array_keys($data['permissions']);
            
            $mandatoryModuleKeys = array_filter($allModuleKeys, function($key) {
                return $key !== 'ncustomer';
            });

            $missingKeys = array_diff($mandatoryModuleKeys, $submittedKeys);

            if (!empty($missingKeys)) {
                $errors['permissions'] = 'The following module permissions are mandatory and were not provided: ' . implode(', ', $missingKeys);
            }
        }

        if (!empty($errors)) {
            $this->sendResponse(200, ["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        // Retrieve the main customer's ACLs for restriction enforcement
        $customerData = $customerModel->getCustomerById($accountToUpdate['CustomerId']);
        $customerAcls = $customerData['acl'] ?? [];

        // Enforce permission restriction: Account ACL cannot exceed Customer ACL
        foreach ($data['permissions'] as $moduleKey => $newLevel) {
            $customerPermissionLevel = $customerAcls[$moduleKey] ?? 0; // Default to 0 (No Access) if customer has no explicit permission
            
            // If the new permission level for the account is greater than the customer's permission level
            if ($newLevel > $customerPermissionLevel) {
                $permissionLevelMap = [
                    0 => 'No Access',
                    1 => 'Hidden',
                    2 => 'Read-Only',
                    3 => 'Edit-Only',
                    4 => 'Full Access'
                ];
                $customerLevelDescription = $permissionLevelMap[$customerPermissionLevel] ?? 'Unknown';
                $newLevelDescription = $permissionLevelMap[$newLevel] ?? 'Unknown';

                $errors['permissions'] = "Cannot grant '{$accountUsername}' (module: {$moduleKey}) a higher permission ('{$newLevelDescription}') than the main customer ('{$customerLevelDescription}').";
                $this->sendResponse(200, ["status" => "error", "message" => "Permission restriction violated.", "errors" => $errors]);
                return;
            }
        }

        $result = $this->account->updateAccountPermissions($id, $data['permissions']);

        if ($result['success']) {
            $newPermissions = $data['permissions'];
            $permissionChanges = [];

            $permissionLevelMap = [
                0 => 'No Access',
                1 => 'Hidden',
                2 => 'Read-Only',
                3 => 'Edit-Only',
                4 => 'Full Access'
            ];

            foreach ($newPermissions as $moduleKey => $newLevel) {
                $oldLevel = $oldPermissions[$moduleKey] ?? null;
                $oldLevelDescription = isset($oldPermissions[$moduleKey]) ? ($permissionLevelMap[$oldLevel] ?? $oldLevel) : 'N/A (new)';
                $newLevelDescription = $permissionLevelMap[$newLevel] ?? $newLevel;

                if ($oldLevel !== $newLevel) {
                    $permissionChanges[] = "{$moduleKey}: '{$oldLevelDescription}' -> '{$newLevelDescription}'";
                }
            }

            foreach ($oldPermissions as $moduleKey => $oldLevel) {
                if (!isset($newPermissions[$moduleKey])) {
                    $oldLevelDescription = $permissionLevelMap[$oldLevel] ?? $oldLevel;
                    $permissionChanges[] = "{$moduleKey}: '{$oldLevelDescription}' -> 'N/A (removed)'";
                }
            }

            $logDescription = "Permissions updated for account '{$accountUsername}' (ID: {$id}) for customer '{$customerName}'.";
            if (!empty($permissionChanges)) {
                $logDescription .= " Changes: " . implode("; ", $permissionChanges);
            } else {
                $logDescription .= " No significant changes detected.";
            }
            $this->logChange('Account Permissions Updated', $logDescription, $id);

            $this->sendResponse(200, ["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => $result['message']]);
        }
    }
}