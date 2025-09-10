<?php
class Otp {
    private $db;
    private $table = 'two_factor_authentication_details';

    public function __construct() {
        $this->db = new Database();
    }

    /**
     * Creates a new OTP record in the database.
     *
     * @param array $data Contains user and OTP information.
     * @return bool True on success, false on failure.
     */
    public function create(array $data) {
        $sql = "INSERT INTO " . $this->table . " 
                  (UserName, Email, OTPSendDate, CustomerId, accountId, VerificationCode, OTPExpiryDate, isEmail) 
                  VALUES 
                  (:UserName, :Email, NOW(), :CustomerId, :accountId, :VerificationCode, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 1)";
        
        $params = [
            'UserName' => $data['username'],
            'Email' => $data['email'],
            'CustomerId' => $data['customerId'],
            'accountId' => $data['accountId'],
            'VerificationCode' => $data['otp']
        ];

        return $this->db->execute($sql, $params)->rowCount() > 0;
    }

    /**
     * Finds the latest, unused OTP for a given user.
     *
     * @param string $username
     * @return array|false The OTP record or false if not found.
     */
    public function findLatestByUsername(string $username) {
        return $this->db->select($this->table, [
            'where' => [
                'UserName' => $username,
                'IsUsed' => 0,
                'OTPExpiryDate' => ['>' => date('Y-m-d H:i:s')]
            ],
            'order_by' => 'OTPSendDate DESC',
            'single' => true
        ]);
    }

    /**
     * Marks an OTP as used.
     *
     * @param int $id The ID of the OTP record.
     * @return bool True on success, false on failure.
     */
    public function markAsUsed(int $id) {
        return $this->db->update($this->table, ['IsUsed' => 1], ['id' => $id]) > 0;
    }
}