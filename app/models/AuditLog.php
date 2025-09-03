<?php
class AuditLog {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Creates a new entry in the adm_loginhistory table.
     * @param array $logData Data for the log entry.
     */
    public function logLoginHistory(array $logData) {
        $query = "INSERT INTO adm_loginhistory 
                  (AccountName, IpAddress, Action, Description, CustomerId, AccountId, AccountType, SessionID, LoginDate) 
                  VALUES 
                  (:AccountName, :IpAddress, :Action, :Description, :CustomerId, :AccountId, :AccountType, :SessionID, NOW())";
        
        $stmt = $this->conn->prepare($query);

        // This safeguard ensures that even if a key is missing from $logData, a default is used.
        $stmt->execute([
            ':AccountName' => $logData['AccountName'] ?? 'N/A',
            ':IpAddress'   => $logData['IpAddress'] ?? 'UNKNOWN',
            ':Action'      => $logData['Action'] ?? 'Undefined Action',
            ':Description' => $logData['Description'] ?? '',
            ':CustomerId'  => $logData['CustomerId'] ?? null,
            ':AccountId'   => $logData['AccountId'] ?? null,
            ':AccountType' => $logData['AccountType'] ?? 'N/A',
            ':SessionID'   => $logData['SessionID'] ?? ''
        ]);
    }
    
    /**
     * Creates a new entry in the adm_dbchangehistory table.
     * @param array $logData Data for the log entry.
     */
    public function logDbChange(array $logData) {
        $query = "INSERT INTO adm_dbchangehistory 
                  (ChangeDate, AccountName, IpAddress, Action, Description, CustomerId, AccountId, AccountType) 
                  VALUES 
                  (NOW(), :AccountName, :IpAddress, :Action, :Description, :CustomerId, :AccountId, :AccountType)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':AccountName' => $logData['AccountName'],
            ':IpAddress'   => $logData['IpAddress'],
            ':Action'      => $logData['Action'],
            ':Description' => $logData['Description'],
            ':CustomerId'  => $logData['CustomerId'],
            ':AccountId'   => $logData['AccountId'],
            ':AccountType' => $logData['AccountType']
        ]);
    }
}
