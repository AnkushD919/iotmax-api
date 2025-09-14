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
}
