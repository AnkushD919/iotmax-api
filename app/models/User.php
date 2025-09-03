<?php
class User {
    private $conn;
    private $table = 'adm_account';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Find a single user by their username.
     * @param string $username
     * @return array|false
     */
    public function findByUsername($username) {
        $query = "SELECT * FROM " . $this->table . " WHERE Username = :username LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':username', $username);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return false;
    }

    /**
     * Reset the fail_login_attempt counter for a user.
     * @param int $id The user's ID
     */
    public function resetFailLoginAttempts($id) {
        $query = "UPDATE " . $this->table . " SET fail_login_attempt = 0 WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
    }

    /**
     * Updates a user's password and resets the force_password_change flag.
     * @param int $id The user's ID.
     * @param string $newPasswordHash The new, hashed password.
     * @return bool True on success, false on failure.
     */
    public function updatePassword($id, $newPasswordHash) {
        // You might want to add password history checks here in the future
        $query = "UPDATE " . $this->table . " 
                  SET Password = :password, force_password_change = 0 
                  WHERE id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':password', $newPasswordHash);
        $stmt->bindParam(':id', $id);

        return $stmt->execute();
    }

        /**
     * Increments the fail_login_attempt counter and locks the account if the threshold is reached.
     * @param int $id The user's ID
     */
    public function updateFailLoginAttempts($id) {
        $query = "UPDATE " . $this->table . " SET fail_login_attempt = fail_login_attempt + 1 WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();

        // After incrementing, check if the account should be locked
        $checkQuery = "SELECT fail_login_attempt FROM " . $this->table . " WHERE id = :id";
        $checkStmt = $this->conn->prepare($checkQuery);
        $checkStmt->bindParam(':id', $id);
        $checkStmt->execute();
        $attempts = $checkStmt->fetchColumn();

        if ($attempts >= 5) {
            $lockQuery = "UPDATE " . $this->table . " SET status = 'locked' WHERE id = :id";
            $lockStmt = $this->conn->prepare($lockQuery);
            $lockStmt->bindParam(':id', $id);
            $lockStmt->execute();
        }
    }

}
