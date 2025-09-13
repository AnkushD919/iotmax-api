<?php

class AclController {
    private $aclModel;
    private Database $db;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->aclModel = new Acl($this->db);
    }

    private function sendResponse($data) {
        // Using the 200-OK-only response pattern from previous requests
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode($data);
    }

    public function updatePermissions() {
        $data = json_decode(file_get_contents("php://input"), true);
        $errors = [];

        if (empty($data['account_id'])) {
            $errors['account_id'] = 'The account_id field is required.';
        }
        if (!isset($data['permissions']) || !is_array($data['permissions'])) {
            $errors['permissions'] = 'The permissions field must be a valid object of module-key/permission-level pairs.';
        }

        if (!empty($errors)) {
            $this->sendResponse(["status" => "error", "message" => "Validation failed.", "errors" => $errors]);
            return;
        }

        $result = $this->aclModel->updatePermissionsForAccount($data['account_id'], $data['permissions']);

        if ($result['success']) {
            $this->sendResponse(["status" => "success", "message" => $result['message']]);
        } else {
            $this->sendResponse(["status" => "error", "message" => $result['message']]);
        }
    }
}
