<?php
class User {
    private Database $db;
    private $table = 'adm_account';

    public function __construct(Database $db) {
        $this->db = $db;
    }

    /**
     * Find a single user by their username.
     * @param string $username
     * @return array|false
     */
    public function findByUsername($username) {
        return $this->db->select($this->table, [
            'where' => ['Username' => $username],
            'single' => true
        ]);
    }

    /**
     * Reset the fail_login_attempt counter for a user.
     * @param int $id The user's ID
     * @return int
     */
    public function resetFailLoginAttempts($id) {
        return $this->db->update($this->table, ['fail_login_attempt' => 0], ['id' => $id]);
    }

    /**
     * Updates a user's password and resets the force_password_change flag.
     * @param int $id The user's ID.
     * @param string $newPasswordHash The new, hashed password.
     * @return int
     */
    public function updatePassword($id, $newPasswordHash) {
        return $this->db->update($this->table, [
            'Password' => $newPasswordHash,
            'force_password_change' => 0
        ], ['id' => $id]);
    }

    /**
     * Increments the fail_login_attempt counter and locks the account if the threshold is reached.
     * @param int $id The user's ID
     */
    public function updateFailLoginAttempts($id) {
        return $this->db->transaction(function($db) use ($id) {
            $db->execute("UPDATE " . $this->table . " SET fail_login_attempt = fail_login_attempt + 1 WHERE id = :id", ['id' => $id]);
            
            $user = $db->select($this->table, [
                'columns' => 'fail_login_attempt',
                'where' => ['id' => $id],
                'single' => true
            ]);

            if ($user && $user['fail_login_attempt'] >= 5) {
                $db->update($this->table, ['status' => 'locked'], ['id' => $id]);
            }
        });
    }

    /**
     * @param $id
     * @return int
     */
    public function updateLastLoginTime($id) {
        return $this->db->update($this->table, ['lastlogintime' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    /**
     * Find a single user by their ID.
     * @param int $id
     * @return array|false
     */
    public function findById($id) {
        return $this->db->select($this->table, [
            'where' => ['id' => $id],
            'single' => true
        ]);
    }

    /**
     * Get user profile and ACL data.
     * @param int $accountId
     * @param int $customerId
     * @param string $userType
     * @return array|false
     */
    public function getAccountDetailsAndAcl($accountId, $customerId, $userType) {
        $userData = $this->db->select($this->table, [
            'columns' => 'id, Username, DisplayName, Email, MobileNumber, CustomerId, category, status, EnableTwoWayAuth, force_password_change, LastLoginTime',
            'where' => [
                'CustomerId' => $customerId,
                'category' => $userType,
                'id' => $accountId
            ],
            'single' => true
        ]);

        if (!$userData) {
            return false; // User not found or criteria mismatch
        }

        $aclWhere = ['ap.account_id' => $accountId];

        $aclData = $this->db->select('acl_permissions ap', [
            'columns' => 'am.module_key, ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => $aclWhere
        ]);

        $formattedAcl = [];
        foreach ($aclData as $aclItem) {
            $formattedAcl[$aclItem['module_key']] = $aclItem['permission_level'];
        }
        $userData['acl'] = $formattedAcl;
        
        return [
            'account_details' => $userData,
        ];
    }

    private function findByUsernameOrEmail($identifier) {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return $this->db->select($this->table, [
                'where' => ['Email' => $identifier],
                'single' => true
            ]);
        } else {
            return $this->findByUsername($identifier);
        }
    }

    public function initiatePasswordReset($identifier) {
        $account = $this->findByUsernameOrEmail($identifier);

        if (!$account) {
            return ['success' => false, 'message' => 'User with that username or email not found.'];
        }

        $generatedPassword = bin2hex(random_bytes(4));

        $updateData = [
            'Password' => hash('sha512', $generatedPassword),
            'force_password_change' => 1
        ];

        $updated = $this->db->update($this->table, $updateData, ['id' => $account['id']]);

        if ($updated) {
            return [
                'success' => true,
                'generatedPassword' => $generatedPassword,
                'email' => $account['Email'],
                'displayName' => $account['DisplayName']
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update password.'];
        }
    }

    /**
     * Get the role of a user by their ID.
     * @param int $userId
     * @return string|null
     */
    public function getRole($userId) {
        $user = $this->db->select($this->table, [
            'columns' => 'category', // Corrected: Using 'category' column for role/type
            'where' => ['id' => $userId],
            'single' => true
        ]);
        $role = $user['category'] ?? null; // Accessing 'category'
        return $role;
    }
}