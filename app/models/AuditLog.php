<?php

class AuditLog {
    
    private Database $db;

    public function __construct(Database $db) {
        $this->db = $db;
    }

    /**
     * Creates a new entry in the adm_loginhistory table.
     * @param array $logData Data for the log entry.
     * @return bool
     */
    public function logLoginHistory(array $logData) {
        $dataToLog = [
            'AccountName' => $logData['AccountName'] ?? 'N/A',
            'IpAddress'   => $logData['IpAddress'] ?? 'UNKNOWN',
            'Action'      => $logData['Action'] ?? 'Undefined Action',
            'Description' => $logData['Description'] ?? '',
            'CustomerId'  => $logData['CustomerId'] ?? null,
            'AccountId'   => $logData['AccountId'] ?? null,
            'AccountType' => $logData['AccountType'] ?? 'N/A',
            'SessionID'   => $logData['SessionID'] ?? '',
            'LoginDate'   => date('Y-m-d H:i:s')
        ];
        return $this->db->insert('adm_loginhistory', $dataToLog);
    }

    /**
     * Creates a new entry in the adm_dbchangehistory table.
     * @param array $logData Data for the log entry.
     * @return bool
     */
    public function logDbChange(array $logData) {
        $dataToLog = [
            'ChangeDate'  => date('Y-m-d H:i:s'),
            'AccountName' => $logData['AccountName'],
            'IpAddress'   => $logData['IpAddress'],
            'Action'      => $logData['Action'],
            'Description' => $logData['Description'],
            'CustomerId'  => $logData['CustomerId'],
            'AccountId'   => $logData['AccountId'],
            'AccountType' => $logData['AccountType']
        ];
        return $this->db->insert('adm_dbchangehistory', $dataToLog);
    }

    /**
     * Logs a logout event. This is an alias for logLoginHistory.
     * @param array $logData Data for the log entry.
     * @return bool
     */
    public function logLogoutHistory(array $logData) {
        return $this->logLoginHistory($logData);
    }

    /**
     * Retrieves filtered, paginated, and sorted audit log entries from adm_loginhistory.
     * @param array $filters Associative array of filters (e.g., ['AccountId' => 1, 'Action' => 'LOGIN']).
     * @param int $limit Maximum number of records to return.
     * @param int $offset Number of records to skip.
     * @param array $orderBy Associative array for sorting (e.g., ['LoginDate' => 'DESC']).
     * @return array
     */
    public function getFilteredLogs(array $filters = [], int $limit = 20, int $offset = 0, array $orderBy = ['LoginDate' => 'DESC']) {
        $options = [
            'limit' => $limit,
            'offset' => $offset,
            'orderBy' => $orderBy,
            'where' => $filters
        ];
        return $this->db->select('adm_loginhistory', $options);
    }
}