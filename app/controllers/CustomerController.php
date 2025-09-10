<?php

class CustomerController {
    private $customer;

    public function __construct() {
        $this->customer = new Customer();
    }

    private function sendResponse($statusCode, $data) {
        header('Content-Type: application/json');
        // Per user request, always send 200 OK and handle errors in the response body.
        http_response_code(200);
        echo json_encode($data);
    }

    public function getAll() {
        // DataTables parameters
        $draw = isset($_GET['draw']) ? intval($_GET['draw']) : 1;
        $start = isset($_GET['start']) ? intval($_GET['start']) : 0;
        $length = isset($_GET['length']) ? intval($_GET['length']) : 10;
        $search_value = isset($_GET['search']['value']) ? $_GET['search']['value'] : '';

        // Ordering
        $order_column_index = isset($_GET['order'][0]['column']) ? intval($_GET['order'][0]['column']) : 0;
        $order_dir = isset($_GET['order'][0]['dir']) ? $_GET['order'][0]['dir'] : 'desc';
        $columns = isset($_GET['columns']) ? $_GET['columns'] : [];

        $sort_by = 'c.CreateDate'; // Default sort column
        if (isset($columns[$order_column_index]['data'])) {
            $dt_column_name = $columns[$order_column_index]['data'];
            $column_map = [
                'id' => 'c.id',
                'accountId' => 'a.id',
                'CustomerName' => 'c.CustomerName',
                'ContactNo' => 'c.ContactNo',
                'Email' => 'c.Email',
                'CreateDate' => 'c.CreateDate',
                'LastUpdated' => 'c.LastUpdated'
            ];
            if (isset($column_map[$dt_column_name])) {
                $sort_by = $column_map[$dt_column_name];
            }
        }

        $params = [
            'limit' => $length,
            'offset' => $start,
            'sort_by' => $sort_by,
            'sort_order' => $order_dir,
            'search_query' => $search_value
        ];

        $result = $this->customer->getCustomersPaginated($params);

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
        $customer = $this->customer->getCustomerById($id);

        if ($customer) {
            $this->sendResponse(200, ["status" => "success", "message" => "Customer retrieved successfully.", "data" => $customer]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => "Customer not found."]);
        }
    }

    public function create() {
        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        // --- Validation Logic ---
        $requiredFields = ['CustomerName', 'username', 'Email', 'ContactNo']; // Password no longer required from input
        foreach ($requiredFields as $field) {
            if (empty($data[$field])) {
                $errors[$field] = "The {$field} field is required.";
            }
        }

        if (!empty($data['Email']) && !filter_var($data['Email'], FILTER_VALIDATE_EMAIL)) {
            $errors['Email'] = 'The Email field must be a valid email address.';
        }
        // --- End Validation Logic ---

        if (!empty($errors)) {
            $this->sendResponse(200, ["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        $result = $this->customer->createCustomerWithAccount($data);

        if ($result['success']) {
            // Send the welcome email with the random password using the global mailer
            $email_body = "<h1>Welcome, {$data['CustomerName']}!</h1>"
                        . "<p>An account has been created for you.</p>"
                        . "<p>Your username is: <b>{$data['username']}</b></p>"
                        . "<p>Your temporary password is: <b>{$result['generatedPassword']}</b></p>"
                        . "<p>You will be required to change this password upon your first login.</p>";
            
            Mailer::send($data['Email'], 'Your New Account at IoTMax', $email_body);

            $this->sendResponse(200, ["status" => "success", "message" => "Customer and account created successfully. A temporary password has been sent to their email."]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => $result['message']]);
        }
    }

    public function update($id) {
        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        // --- Validation Logic ---
        if (empty($data)) {
            $this->sendResponse(200, ["status" => "error", "message" => "No data provided for update."]);
            return;
        }

        // Validate email format if provided
        if (isset($data['Email']) && !filter_var($data['Email'], FILTER_VALIDATE_EMAIL)) {
            $errors['Email'] = 'The Email field must be a valid email address.';
        }
        // --- End Validation Logic ---

        if (!empty($errors)) {
            $this->sendResponse(200, ["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        $result = $this->customer->updateCustomer($id, $data);

        if ($result['success']) {
            $this->sendResponse(200, ["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => $result['message']]);
        }
    }

    public function delete($id) {
        if ($this->customer->deleteCustomer($id)) {
            $this->sendResponse(200, ["status" => "success", "message" => "Customer deleted successfully."]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => "Failed to delete customer."]);
        }
    }

    public function updatePermissions() {
        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        if (empty($data['customer_id'])) {
            $errors['customer_id'] = 'The customer_id field is required.';
        }
        if (!isset($data['permissions']) || !is_array($data['permissions'])) {
            $errors['permissions'] = 'The permissions field must be a valid object of module-key/permission-level pairs.';
        }

        if (!empty($errors)) {
            $this->sendResponse(200, ["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        // Get the account_id from the provided customer_id
        $accountId = $this->customer->getPrimaryAccountId($data['customer_id']);

        if (!$accountId) {
            $this->sendResponse(200, ["status" => "error", "message" => "No primary account found for the given customer_id."]);
            return;
        }

        $result = $this->customer->updateCustomerPermissions($accountId, $data['permissions']);

        if ($result['success']) {
            $this->sendResponse(200, ["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => $result['message']]);
        }
    }
}