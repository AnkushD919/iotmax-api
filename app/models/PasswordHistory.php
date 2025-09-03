<?php
class PasswordHistory {
    private $conn;
    private $table = 'adm_password_history';

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Checks if a given password hash has been used in the last 6 entries for a user.
     * @param int $userId The ID of the user.
     * @param string $newPasswordHash The new password hash to check.
     * @return bool True if the password has been used before, false otherwise.
     */
    public function isPasswordReused(int $userId, string $newPasswordHash): bool {
        $query = "SELECT password_hash FROM 
                  (SELECT password_hash FROM " . $this->table . " WHERE user_id = :userId ORDER BY created_on DESC LIMIT 6) AS last_passwords 
                  WHERE password_hash = :newPasswordHash";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':userId', $userId);
        $stmt->bindParam(':newPasswordHash', $newPasswordHash);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
    }

    /**
     * Saves a new password hash to the user's history.
     * @param int $userId The ID of the user.
     * @param string $passwordHash The new password hash to save.
     */
    public function save(int $userId, string $passwordHash) {
        $query = "INSERT INTO " . $this->table . " (user_id, password_hash) VALUES (:userId, :passwordHash)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':userId', $userId);
        $stmt->bindParam(':passwordHash', $passwordHash);
        $stmt->execute();
    }
}
