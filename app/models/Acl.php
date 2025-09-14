<?php

class Acl {
    
    private Database $db;

    public function __construct(Database $db) {
        $this->db = $db;
    }

    public function getAllModuleKeys(): array
    {
        $modules = $this->db->select('acl_modules', [
            'columns' => 'module_key'
        ]);
        return $modules ? array_column($modules, 'module_key') : [];
    }

    public function getPermissionLevel($accountId, $moduleKey) {
        $permission = $this->db->select('acl_permissions ap', [
            'columns' => 'ap.permission_level',
            'joins' => [
                ['type' => 'INNER JOIN', 'table' => 'acl_modules am', 'on' => 'ap.module_id = am.id']
            ],
            'where' => [
                'ap.account_id' => $accountId,
                'am.module_key' => $moduleKey
            ],
            'single' => true
        ]);

        return $permission ? $permission['permission_level'] : 0;
    }

    public function updatePermissionsForAccount($accountId, $permissions) {
        try {
            return $this->db->transaction(function($db) use ($accountId, $permissions) {
                // 1. Get all module IDs from the module keys provided
                $moduleKeys = array_keys($permissions);
                if (empty($moduleKeys)) {
                    // If no permissions are provided, just delete all existing ones.
                    $db->delete('acl_permissions', ['account_id' => $accountId]);
                    return ['success' => true, 'message' => 'All permissions have been removed for the account.'];
                }

                $modules = $db->select('acl_modules', [
                    'columns' => 'id, module_key',
                    'where' => ['module_key' => ['IN' => $moduleKeys]]
                ]);

                $moduleIdMap = array_column($modules, 'id', 'module_key');

                // 2. Delete all existing permissions for this account
                $db->delete('acl_permissions', ['account_id' => $accountId]);

                // 3. Validate and insert the new permissions
                $permissionsToInsert = [];
                foreach ($permissions as $moduleKey => $permissionLevel) {
                    // Validate the permission level is a valid integer (1-4)
                    if (!is_int($permissionLevel) || $permissionLevel < 1 || $permissionLevel > 4) {
                        continue; // Skip invalid permission levels
                    }

                    // A permission level of 1 means hidden/no access, so we don't store it.
                    // Also skip if the module key from the request is not a valid module.
                    if ($permissionLevel == 1 || !isset($moduleIdMap[$moduleKey])) {
                        continue;
                    }

                    $permissionsToInsert[] = [
                        'account_id' => $accountId,
                        'module_id' => $moduleIdMap[$moduleKey],
                        'permission_level' => $permissionLevel // Store the integer value
                    ];
                }

                if (!empty($permissionsToInsert)) {
                    $db->insertBatch('acl_permissions', $permissionsToInsert);
                }

                return ['success' => true, 'message' => 'ACL permissions updated successfully.'];
            });
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
