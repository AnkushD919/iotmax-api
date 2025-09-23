<?php
use Firebase\JWT\JWT;

class AuthController {
    private $userModel;
    private $otpModel;
    private $passwordHistoryModel;
    private $auditLogModel;
    private Database $db;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->userModel = new User($this->db);
        $this->otpModel = new Otp($this->db);
        $this->passwordHistoryModel = new PasswordHistory($this->db);
        $this->auditLogModel = new AuditLog($this->db);
    }
    
    private function sendResponse($statusCode, $data) {
        // Per user request, always send 200 OK and handle errors in the response body.
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode($data);
        exit();
    }

    /**
     * The single, unified endpoint to handle the entire authentication flow.
     */
    public function authenticate() {
        
        $data = json_decode(file_get_contents("php://input"));

        if (empty($data->action) || empty($data->username)) {
            $this->sendResponse(400, ['message' => 'An action and username are required.']);
        }

        // Use a switch statement to handle different states of the login process
        switch ($data->action) {
            case 'LOGIN':
                $this->handleInitialLogin($data);
                break;
            case 'VERIFY_OTP':
                $this->handleOtpVerification($data);
                break;
            case 'CHANGE_PASSWORD':
                $this->handlePasswordChange($data);
                break;
            case 'FORCE_CHANGE_PASSWORD':
                $this->forceChangePassword($data);
                break;
            default:
                $this->sendResponse(400, ['message' => 'Invalid action specified.']);
        }
    }

    private function handleInitialLogin($data) {
        if (empty($data->password)) {
            $this->sendResponse(400, ['message' => 'Password is required to log in.']);
        }
        
        $account = $this->userModel->findByUsername($data->username);
        
        // --- Logging Logic ---
        $loginStatus = 'Failed';
        if ($account && hash('sha512', $data->password) === $account['Password']) {
            $loginStatus = 'Success';
        }
        $logData = [
            'AccountName' => $account['DisplayName'] ?? 'N/A',
            'IpAddress'   => $this->getIpAddress(),
            'Action'      => 'Login',
            'Description' => $loginStatus === 'Success' ? 'User successfully logged in.' : 'Failed login attempt.',
            'CustomerId'  => $account['CustomerId'] ?? null,
            'AccountId'   => $account['id'] ?? null,
            'AccountType' => $account['category'] ?? 'N/A',
            'SessionID'   => session_id() // Note: This might be empty in a stateless API
        ];
        $this->auditLogModel->logLoginHistory($logData);

        // --- Improved Authentication Logic ---
        if ($loginStatus === 'Failed') {
            if ($account) $this->userModel->updateFailLoginAttempts($account['id']);
            $this->sendResponse(401, ['message' => 'The username or password you entered is incorrect.']);
        }
        
        if ($account['status'] !== 'active') {
            $this->sendResponse(403, ['message' => 'This account is currently ' . $account['status'] . '. Please contact support.']);
        }

        $this->userModel->resetFailLoginAttempts($account['id']);

        if ($account['force_password_change'] == 1) {
            $this->sendResponse(200, ['next_action' => 'FORCE_CHANGE_PASSWORD', 'message' => 'For your security, you must change your password to continue.']);
        } elseif ($account['EnableTwoWayAuth'] == 1) {
            $this->generateAndSendOtp($account);
        } else {
            $this->issueJwtAndRespond($account);
        }
    }

    private function handleOtpVerification($data) {
        if (empty($data->otp)) {
            $this->sendResponse(400, ['message' => 'OTP is required for verification.']);
        }

        $otpRecord = $this->otpModel->findLatestByUsername($data->username);
        if ($otpRecord && $otpRecord['VerificationCode'] == $data->otp) {
            $this->otpModel->markAsUsed($otpRecord['id']);
            $account = $this->userModel->findByUsername($data->username);
            $this->issueJwtAndRespond($account);
        } else {
            $this->sendResponse(401, ['message' => 'Invalid or expired OTP.']);
        }
    }

    private function handlePasswordChange($data) {
        // 1. Validate input
        if (empty($data->current_password) || empty($data->new_password)) {
            $this->sendResponse(400, ['message' => 'Current password and new password are required.']);
        }
        
        $account = $this->userModel->findByUsername($data->username);
        
        // 2. Verify the user's CURRENT password
        if (hash('sha512', $data->current_password) !== $account['Password']) {
            $this->logDbActivity('Password Change Failed', 'Incorrect current password provided.', $account);
            $this->sendResponse(401, ['message' => 'Your current password is incorrect.']);
        }

        // 3. Enforce password complexity and history rules
        if (strlen($data->new_password) < 14) {
            $this->sendResponse(400, ['message' => 'New password must be at least 14 characters long.']);
        }
        $newHashedPassword = hash('sha512', $data->new_password);
        if ($this->passwordHistoryModel->isPasswordReused($account['id'], $newHashedPassword)) {
            $this->sendResponse(400, ['message' => 'You cannot reuse one of your last 6 passwords.']);
        }

        // 4. Update the password in the main account table
        if ($this->userModel->updatePassword($account['id'], $newHashedPassword)) {
            // 5. Save the new password to the history table
            $this->passwordHistoryModel->save($account['id'], $newHashedPassword);
            
            // 6. Log the successful change
            $this->logDbActivity('Password Changed', 'User successfully changed their password.', $account);
            
            $this->sendResponse(200, ['message' => 'Password changed successfully. Please log in again.']);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update password.']);
        }
    }

    private function forceChangePassword($data) {
        // 1. Validate input
        if (empty($data->current_password) || empty($data->new_password)) {
            $this->sendResponse(400, ['message' => 'Current password and new password are required.']);
        }
        
        $account = $this->userModel->findByUsername($data->username);
        
        // 2. Verify the user's CURRENT password (the temporary one)
        if (hash('sha512', $data->current_password) !== $account['Password']) {
            $this->logDbActivity('Password Change Failed', 'Incorrect current password provided.', $account);
            $this->sendResponse(401, ['message' => 'Your current password is incorrect.']);
        }

        // 3. Enforce password complexity and history rules
        if (strlen($data->new_password) < 14) {
            $this->sendResponse(400, ['message' => 'New password must be at least 14 characters long.']);
        }
        $newHashedPassword = hash('sha512', $data->new_password);
        if ($this->passwordHistoryModel->isPasswordReused($account['id'], $newHashedPassword)) {
            $this->sendResponse(400, ['message' => 'You cannot reuse one of your last 6 passwords.']);
        }

        // 4. Update the password
        if ($this->userModel->updatePassword($account['id'], $newHashedPassword)) {
            // 5. Save to history
            $this->passwordHistoryModel->save($account['id'], $newHashedPassword);
            
            // Note: The `updatePassword` method in the User model also resets the `force_password_change` flag.

            // 6. Log the activity
            $this->logDbActivity('Forced Password Change', 'User successfully completed a forced password change.', $account);
            
            // 7. Issue JWT and respond
            $this->issueJwtAndRespond($account);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update password.']);
        }
    }
    
    // --- Helper Methods ---
    
    private function generateAndSendOtp($account) {
        $otp = rand(100000, 999999);
        $otpData = [
            'username'   => $account['Username'],
            'email'      => $account['Email'] ?? 'not-found@example.com',
            'customerId' => $account['CustomerId'],
            'accountId'  => $account['id'],
            'otp'        => $otp
        ];
        
        if ($this->otpModel->create($otpData)) {
            // In a real app, an email/SMS would be sent here.
            $this->sendResponse(200, [
                'next_action' => 'REQUIRE_OTP_VERIFICATION',
                'message' => 'An OTP has been sent.',
                'otp_for_testing' => $otp // For easy testing
            ]);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to generate OTP.']);
        }
    }
    
    private function issueJwtAndRespond($account) {
        $this->userModel->updateLastLoginTime($account['id']);
        $secret_key = $_ENV['JWT_SECRET_KEY'];
        $payload = [
            'iat' => time(),
            'exp' => time() + 3600,
            'data' => [
                'accountId' => $account['id'],
                'username' => $account['Username'],
                'displayName' => $account['DisplayName'],
                'userType' => $account['category'],
                'customerId' => $account['CustomerId']
            ]
        ];
        $jwt = JWT::encode($payload, $secret_key, 'HS256');
        
        $this->sendResponse(200, [
            'status' => 'success',
            'token' => $jwt
        ]);
    }
    
    public function getAccountDetails() {
        $user_data = AuthMiddleware::getDecodedToken();
        if (!is_object($user_data) || !isset($user_data->data)) {
            $this->sendResponse(401, ['message' => 'Authentication data missing or malformed.']);
        }

        $accountId = $user_data->data->accountId;
        $customerId = $user_data->data->customerId; // Assuming CustomerId is in the token
        $userType = $user_data->data->userType;     // Assuming userType is in the token

        $accountDetailsAndAcl = $this->userModel->getAccountDetailsAndAcl($accountId, $customerId, $userType);

        if ($accountDetailsAndAcl) {
            $this->sendResponse(200, [
                'message' => 'Account details and ACL data retrieved successfully!',
                'data' => $accountDetailsAndAcl['account_details']
            ]);
        } else {
            $this->sendResponse(404, ['message' => 'User account details or ACL data not found.']);
        }
    }

    private function getIpAddress() {
        return $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    }

    private function logDbActivity(string $action, string $description, array $account) {
        $logData = [
            'AccountName' => $account['DisplayName'],
            'IpAddress'   => $this->getIpAddress(),
            'Action'      => $action,
            'Description' => $description,
            'CustomerId'  => $account['CustomerId'],
            'AccountId'   => $account['id'],
            'AccountType' => $account['category'] ?? 'N/A'
        ];
        $this->auditLogModel->logDbChange($logData);
    }

    public function logout() {
        // Since this route is protected by middleware, we can access the token data
        $user_data = AuthMiddleware::getDecodedToken();
        
        if ($user_data) {
            // Find the account to get all details for the log
            $account = $this->userModel->findByUsername($user_data->data->username);
            if ($account) {
                // Log the successful logout event
                $this->auditLogModel->logLogoutHistory([
                    'AccountName' => $account['DisplayName'],
                    'IpAddress'   => $this->getIpAddress(),
                    'Action'      => 'Logout',
                    'Description' => 'User successfully logged out.',
                    'CustomerId'  => $account['CustomerId'],
                    'AccountId'   => $account['id'],
                    'AccountType' => $account['category'] ?? 'N/A',
                    'SessionID'   => session_id() // Note: This might be empty in a stateless API
                ]);
            }
        }
        
        $this->sendResponse(200, ['message' => 'You have been successfully logged out.']);
    }

    public function resetPassword() {
        $data = json_decode(file_get_contents("php://input"), true);

        $identifier = $data['username'] ?? $data['email'] ?? null;

        if (empty($identifier)) {
            $this->sendResponse(200, ["status" => "error", "message" => "A username or email is required."]);
            return;
        }

        $result = $this->userModel->initiatePasswordReset($identifier);

        if ($result['success']) {
            // Send the password reset email
            $email_to = $result['email'];
            $subject = 'Your Password Has Been Reset';
            $body = "<h1>Password Reset</h1>"
                    . "<p>Hello, {$result['displayName']}.</p>"
                    . "<p>Your password has been reset.</p>"
                    . "<p>Your new temporary password is: <b>{$result['generatedPassword']}</b></p>"
                    . "<p>You will be required to change this password upon your next login.</p>";
            
            // Use the global Mailer class
            Mailer::send($email_to, $subject, $body);

            $this->sendResponse(200, ["status" => "success", "message" => "Password has been reset successfully and an email has been sent to the user."]);
        } else {
            $this->sendResponse(200, ["status" => "error", "message" => $result['message']]);
        }
    }
}