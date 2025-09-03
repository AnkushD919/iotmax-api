<?php
class Otp {
    private $conn;
    private $table = 'two_factor_authentication_details';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Creates a new OTP record in the database.
     *
     * @param array $data Contains user and OTP information.
     * @return bool True on success, false on failure.
     */
    public function create(array $data) {
        $query = "INSERT INTO " . $this->table . " 
                  (UserName, Email, OTPSendDate, CustomerId, accountId, VerificationCode, OTPExpiryDate, isEmail) 
                  VALUES 
                  (:UserName, :Email, NOW(), :CustomerId, :accountId, :VerificationCode, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 1)";

        $stmt = $this->conn->prepare($query);

        // Bind parameters
        $stmt->bindParam(':UserName', $data['username']);
        $stmt->bindParam(':Email', $data['email']);
        $stmt->bindParam(':CustomerId', $data['customerId']);
        $stmt->bindParam(':accountId', $data['accountId']);
        $stmt->bindParam(':VerificationCode', $data['otp']);

        return $stmt->execute();
    }

    /**
     * Finds the latest, unused OTP for a given user.
     *
     * @param string $username
     * @return array|false The OTP record or false if not found.
     */
    public function findLatestByUsername(string $username) {
        $query = "SELECT * FROM " . $this->table . " 
                  WHERE UserName = :UserName AND IsUsed = 0 AND OTPExpiryDate > NOW() 
                  ORDER BY OTPSendDate DESC 
                  LIMIT 1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':UserName', $username);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return false;
    }

    /**
     * Marks an OTP as used.
     *
     * @param int $id The ID of the OTP record.
     * @return bool True on success, false on failure.
     */
    public function markAsUsed(int $id) {
        $query = "UPDATE " . $this->table . " SET IsUsed = 1 WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        return $stmt->execute();
    }
}
