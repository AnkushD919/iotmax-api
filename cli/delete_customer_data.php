<?php
require_once dirname(__DIR__) . '/config/Database.php';
require_once dirname(__DIR__) . '/app/models/Customer.php';
require_once dirname(__DIR__) . '/app/models/AuditLog.php'; // For logging within the background process

// Basic logging function for the CLI script
function cli_log(string $message): void {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] [CLI_DELETE_CUSTOMER] " . $message . PHP_EOL;
    file_put_contents(dirname(__DIR__) . '/cli_delete_customer.log', $logEntry, FILE_APPEND);
}

cli_log("Script started.");

// Ensure customer ID is provided as an argument
if (!isset($argv[1])) {
    cli_log("Error: Customer ID not provided.");
    exit(1);
}

$customerId = (int) $argv[1];
cli_log("Attempting to delete data for Customer ID: {$customerId}");

try {
    $database = new Database();
    $db = $database->getConnection();
    $customerModel = new Customer($db);
    $auditLogModel = new AuditLog($db); // Initialize AuditLog for this script

    // Start a transaction for atomicity
    $db->beginTransaction();

    // 1. Get account ID associated with the customer
    $accountId = $customerModel->getPrimaryAccountId($customerId);
    if (!$accountId) {
        cli_log("No primary account found for Customer ID: {$customerId}. Skipping account and ACL deletion.");
    } else {
        // 2. Delete ACL permissions related to the account
        $db->delete('acl_permissions', ['account_id' => $accountId]);
        cli_log("Deleted ACL permissions for Account ID: {$accountId}");

        // 3. Delete the account record
        $db->delete('adm_account', ['id' => $accountId]);
        cli_log("Deleted account record for Account ID: {$accountId}");
    }

    // 4. Finally, delete the customer record
    $db->delete('adm_customer', ['id' => $customerId]);
    cli_log("Deleted customer record for Customer ID: {$customerId}");

    $db->commit();
    cli_log("Successfully deleted all related data for Customer ID: {$customerId}");

    // Log the action in adm_dbchangehistory as well
    $auditLogModel->logDbChange([
        'AccountName' => 'System (CLI)', // Indicate it's a system action
        'IpAddress'   => 'N/A',
        'Action'      => 'Customer Hard Delete',
        'Description' => "All data for Customer ID: {$customerId} has been permanently deleted by background process.",
        'CustomerId'  => $customerId,
        'AccountId'   => null, // No specific account for this system action
        'AccountType' => 'System'
    ]);

} catch (Exception $e) {
    $db->rollBack();
    cli_log("Error deleting data for Customer ID {$customerId}: " . $e->getMessage());
    exit(1);
}

cli_log("Script finished.");
exit(0);