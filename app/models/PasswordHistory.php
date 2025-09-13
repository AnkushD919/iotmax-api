<?php
class PasswordHistory {
    private Database $db;
    private $table = 'adm_password_history';

    public function __construct(Database $db) {
        $this->db = $db;
    }

    /**
     * Checks if a given password hash has been used in the last 6 entries for a user.
     * @param int $userId The ID of the user.
     * @param string $newPasswordHash The new password hash to check.
     * @return bool True if the password has been used before, false otherwise.
     */
    public function isPasswordReused(int $userId, string $newPasswordHash): bool {
        $sql = "SELECT password_hash FROM 
                  (SELECT password_hash FROM " . $this->table . " WHERE user_id = :userId ORDER BY created_on DESC LIMIT 6) AS last_passwords 
                  WHERE password_hash = :newPasswordHash";
        
        $params = [
            'userId' => $userId,
            'newPasswordHash' => $newPasswordHash
        ];

        return $this->db->execute($sql, $params)->rowCount() > 0;
    }

    /**
     * Saves a new password hash to the user's history.
     * @param int $userId The ID of the user.
     * @param string $passwordHash The new password hash to save.
     * @return bool
     */
    public function save(int $userId, string $passwordHash) {
        return $this->db->insert($this->table, [
            'user_id' => $userId,
            'password_hash' => $passwordHash
        ]);
    }
}