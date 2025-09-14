<?php

class AuditLogController {
    private $database;
    private $auditLogModel;
    private $userModel;

    public function __construct($database) {
        $this->database = $database;
        $this->auditLogModel = new AuditLog($database);
        $this->userModel = new User($database);
    }

    public function getAll() {
        header('Content-Type: application/json');
        try {
            // Get the authenticated user's decoded token from the AuthMiddleware
            $decodedToken = AuthMiddleware::getDecodedToken();
            if (!$decodedToken || !isset($decodedToken->data->accountId)) { // Correctly access accountId from nested 'data' object
                http_response_code(401);
                echo json_encode(['status' => 'error', 'message' => 'Unauthorized: No authenticated user or account ID not found in token data.']);
                return;
            }
            $userId = $decodedToken->data->accountId;

            // Check if the authenticated user is a superadmin
            $userRole = $this->userModel->getRole($userId);

            if ($userRole !== 'SuperAdmin') {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Forbidden: Only superadmins can access audit logs.']);
                return;
            }

            // Parse query parameters for filtering, pagination, and sorting
            $filters = [];
            $allowedFilterKeys = ['AccountId', 'Action', 'IpAddress', 'AccountName', 'Description', 'CustomerId', 'AccountType', 'SessionID']; // Whitelist allowed filter keys

            foreach ($_GET as $key => $value) {
                if (in_array($key, ['limit', 'offset', 'sortBy', 'sortOrder'])) {
                    continue; // Skip pagination and sorting parameters
                }

                // Only apply filters for allowed keys
                if (in_array($key, $allowedFilterKeys)) {
                    // Apply LIKE for string fields, exact match for others (e.g., numeric IDs)
                    if (is_string($value) && !is_numeric($value)) {
                        $filters[$key] = ['LIKE' => '%' . $value . '%'];
                    } else {
                        $filters[$key] = $value;
                    }
                }
            }

            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
            $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

            $orderBy = ['LoginDate' => 'DESC']; // Default sort
            if (isset($_GET['sortBy']) && isset($_GET['sortOrder'])) {
                $orderBy = [$_GET['sortBy'] => $_GET['sortOrder']];
            }

            $logs = $this->auditLogModel->getFilteredLogs($filters, $limit, $offset, $orderBy);
            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $logs]);

        } catch (Exception $e) {
            http_response_code(500);
            error_log("AuditLogController Error: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve audit logs.', 'detail' => 'An internal server error occurred.']);
        }
    }
}