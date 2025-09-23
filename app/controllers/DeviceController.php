<?php

class DeviceController {
    private $device;
    private $db;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->device = new Device($this->db);
    }

    private function sendResponse($statusCode, $data) {
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode($data);
    }

    public function getModemStatus() {
        $token = AuthMiddleware::getDecodedToken();
        $userType = $token->data->userType ?? null;
        $customerId = $token->data->customerId ?? null;
        $accountId = $token->data->accountId ?? null;

        $aclModel = new Acl($this->db);
        $permissionLevel = $aclModel->getPermissionLevel($accountId, 'nmodem');

        if ($permissionLevel < 2) {
            $this->sendResponse(403, ["status" => "error", "message" => "Access denied."]);
            return;
        }

        $requestData = $_REQUEST;

        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';

        $params = [
            'limit' => $requestData['length'] ?? 10,
            'offset' => $requestData['start'] ?? 0,
            'sort_by' => $requestData['order'][0]['column'] ?? 'id',
            'sort_order' => $requestData['order'][0]['dir'] ?? 'desc',
            'search_query' => $requestData['search']['value'] ?? '',
            'search_field' => $requestData['searchField'] ?? '',
            'search_value' => $requestData['searchValue'] ?? '',
            'btn_val' => $requestData['btnval'] ?? '',
            'customerId' => $customerId,
            'locationName' => $customer['LocationName'] ?? '',
            'timezone' => $timezone
        ];

        $result = $this->device->getModemStatusPaginated($params);

        $response = [
            "draw" => intval($requestData['draw'] ?? 1),
            "recordsTotal" => $result['recordsTotal'],
            "recordsFiltered" => $result['recordsFiltered'],
            "data" => $result['data']
        ];

        $this->sendResponse(200, $response);
    }

    public function getDeviceEvents() {
        $token = AuthMiddleware::getDecodedToken();
        $userType = $token->data->userType ?? 'customer'; // Default to customer
        $customerId = $token->data->customerId ?? null;
        $accountId = $token->data->accountId ?? null;
    
        $aclModel = new Acl($this->db);
        $permissionLevel = $aclModel->getPermissionLevel($accountId, 'device_events');
    
        if ($permissionLevel < 2) {
            $this->sendResponse(403, ["status" => "error", "message" => "Access denied."]);
            return;
        }
    
        $requestData = $_REQUEST;

        $datatableColumns = [
            0 => "id",
            1 => "mac_address",
            2 => "device_id",
            3 => "uptime",
            4 => "status",
            5 => "last_checkin",
            6 => "Date",
        ];
    
        if (empty($requestData['mac_address']) || empty($requestData['startDate']) || empty($requestData['endDate'])) {
            $this->sendResponse(400, ["status" => "error", "message" => "Missing required parameters: mac_address, startDate, endDate."]);
            return;
        }
    
        $customerModel = new Customer($this->db);
        $customer = $customerModel->getCustomerById($customerId);
        $timezone = $customer['Timezone'] ?? 'UTC';
    
        // Superadmin can see all data, so we pass a null customerId to the model.
        $requestCustomerId = ($userType === 'superadmin') ? null : $customerId;

        $params = [
            'limit' => $requestData['length'] ?? 10,
            'offset' => $requestData['start'] ?? 0,
            'sort_by' => $datatableColumns[$requestData['order'][0]['column']] ?? 'id',
            'sort_order' => $requestData['order'][0]['dir'] ?? 'desc',
            'mac_address' => $requestData['mac_address'],
            'start_date' => $requestData['startDate'],
            'end_date' => $requestData['endDate'],
            'timezone' => $timezone,
            'search_query' => $requestData['search']['value'] ?? '',
            'customerId' => $requestCustomerId, 
        ];
    
        $result = $this->device->getDeviceEvents($params);
    
        $response = [
            "draw" => intval($requestData['draw'] ?? 1),
            "recordsTotal" => $result['recordsTotal'],
            "recordsFiltered" => $result['recordsFiltered'],
            "data" => $result['data']
        ];
    
        $this->sendResponse(200, $response);
    }

    public function getDeviceById($id) {
        $token = AuthMiddleware::getDecodedToken();
        $userType = $token->data->userType ?? 'customer'; // Default to customer
        $accountId = $token->data->accountId ?? null;
        $customerId = $token->data->customerId ?? null;

        $aclModel = new Acl($this->db);
        $permissionLevel = $aclModel->getPermissionLevel($accountId, 'device');

        if ($permissionLevel < 2) {
            $this->sendResponse(403, ["status" => "error", "message" => "Access denied."]);
            return;
        }

        // Superadmin can see any device, so we pass a null customerId to the model.
        $requestCustomerId = ($userType === 'superadmin') ? null : $customerId;

        $device = $this->device->getById($id, $requestCustomerId);

        if ($device) {
            $this->sendResponse(200, ["status" => "success", "data" => $device]);
        } else {
            $this->sendResponse(404, ["status" => "error", "message" => "Device not found."]);
        }
    }
}
