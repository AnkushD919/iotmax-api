<?php

class Device {
    private Database $db;
    private $table = 'device_info';

    public function __construct(Database $db) {
        $this->db = $db;
    }

    public function getModemStatusPaginated($params = []) {
        $limit = $params['limit'] ?? 10;
        $offset = $params['offset'] ?? 0;
        $sort_by_index = $params['sort_by'] ?? 0;
        $sort_order = $params['sort_order'] ?? 'desc';
        $search_query = $params['search_query'] ?? '';
        $search_field = $params['search_field'] ?? '';
        $search_value = $params['search_value'] ?? '';
        $btn_val = $params['btn_val'] ?? '';
        $customerId = $params['customerId'] ?? null;
        $locationName = $params['locationName'] ?? '';
        $timezone = $params['timezone'] ?? 'UTC';

        $datatableColumns = [
            0 => "id",
            1 => "MacAddress",
            2 => "ConfigDeviceId",
            3 => "ServiceId",
            4 => "VpnIpAddress",
            5 => "lan_porta_status",
            6 => "lan_portb_status",
            7 => "wan_port_status",
            8 => "device_port_status",
            9 => "lana_fault_reason",
            10 => "wifi_fault_reason",
        ];

        $sort_by = $datatableColumns[$sort_by_index] ?? 'id';
        if (!in_array($sort_by, $datatableColumns)) {
            $sort_by = 'id';
        }

        if (!in_array(strtolower($sort_order), ['asc', 'desc'])) {
            $sort_order = 'desc';
        }

        $columns = 'device_info.id, MacAddress, ConfigDeviceId, ServiceId, VpnIpAddress, lan_porta_status, is_lana_connected, lana_fault_reason, lan_portb_status, is_lanb_connected, lanb_fault_reason, wifi_fault_reason, wan_port_status, device_port_status, is_snmp, is_mqtt, UNIX_TIMESTAMP(LastCheckIn) as LastCheckIn, UNIX_TIMESTAMP(CheckinTime) as CheckinTimeInt';

        $whereClause = 'WHERE 1=1';
        $queryParams = [];

        if ($customerId) {
            $whereClause .= ' AND CustomerId = ?';
            $queryParams[] = $customerId;
        }

        if ($locationName != '') {
            if ($locationName == 'Madhya Pradesh') {
                $whereClause .= " AND (LocationName LIKE '%Madhya Pradesh%' OR LocationName LIKE '%Chhattisgarh%') ";
            } else if ($locationName == 'Bihar') {
                $whereClause .= " AND (LocationName LIKE '%Bihar%' OR LocationName LIKE '%Jharkhand%') ";
            } else if ($locationName == 'PUNJAB-HARYANA') {
                $whereClause .= " AND (LocationName LIKE '%punjab%' OR LocationName LIKE '%PUNJAB-HARYANA%') ";
            } else {
                $whereClause .= " AND LocationName Like ?";
                $queryParams[] = '%' . $locationName . '%';
            }
        }

        if (!empty($btn_val)) {
            if ($btn_val == 1) {
                $whereClause .= ' AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 7200';
            } else if ($btn_val == 2) {
                $whereClause .= ' AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) >= 7200';
            } else if ($btn_val == 3) {
                $whereClause .= " AND (lana_fault_reason <> '' OR lanb_fault_reason <> '' OR wifi_fault_reason <> '') AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) >= 7200";
            } else if ($btn_val == 4) {
                $whereClause .= " AND (lana_fault_reason <> '' OR lanb_fault_reason <> '' OR wifi_fault_reason <> '') AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 7200";
            } else if ($btn_val == 5) {
                $whereClause .= " AND (UNIX_TIMESTAMP() - UNIX_TIMESTAMP(LastCheckIn)) > 7200 AND CreatedDate >= CURRENT_DATE - INTERVAL '7' DAY";
            } else if ($btn_val == 6) {
                $whereClause .= " AND (UNIX_TIMESTAMP() - UNIX_TIMESTAMP(LastCheckIn)) > 7200 AND CreatedDate >= CURRENT_DATE - INTERVAL '1' MONTH";
            } else if ($btn_val == 7) {
                $whereClause .= " AND (UNIX_TIMESTAMP() - UNIX_TIMESTAMP(LastCheckIn)) > 7200 AND  CreatedDate < CURRENT_DATE - INTERVAL '1' MONTH";
            }
        }

        if (NULL != $search_field && NULL != $search_value) {
            $searchValueLower = strtolower($search_value);
            if ($search_field == 'MacAddress') {
                $whereClause .= " AND MacAddress LIKE ?";
                $queryParams[] = '%' . $search_value . '%';
            } else if ($search_field == 'Deviceid') {
                $whereClause .= " AND ConfigDeviceId LIKE ?";
                $queryParams[] = '%' . $search_value . '%';
            } else if ($search_field == 'lanastatus') {
                if ($searchValueLower == 'up') {
                    $whereClause .= " AND lan_porta_status LIKE '%1%'  AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 7200 ";
                } else if ($searchValueLower == 'down') {
                    $whereClause .= " AND lan_porta_status LIKE '%0%' ";
                } else if ($searchValueLower == 'connected') {
                    $whereClause .= " AND is_lana_connected LIKE '%1%'  AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 7200 ";
                } else {
                    $whereClause .= " AND is_lana_connected LIKE '%0%' ";
                }
            } else if ($search_field == 'lanbstatus') {
                if ($searchValueLower == 'up') {
                    $whereClause .= " AND lan_portb_status LIKE '%1%'  AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 9000 ";
                } else if ($searchValueLower == 'down') {
                    $whereClause .= " AND lan_portb_status LIKE '%0%' ";
                } else if ($searchValueLower == 'connected') {
                    $whereClause .= " AND is_lanb_connected LIKE '%1%'  AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 9000 ";
                } else {
                    $whereClause .= " AND is_lanb_connected LIKE '%0%' ";
                }
            } else if ($search_field == 'WANstatus') {
                if ($searchValueLower == 'up') {
                    $whereClause .= " AND wan_port_status LIKE '%1%'  AND (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(LastCheckIn)) <= 9000 ";
                } else if ($searchValueLower == 'down') {
                    $whereClause .= " AND wan_port_status LIKE '%0%' ";
                } else {
                    $whereClause .= " AND is_lanb_connected LIKE '%0%' ";
                }
            } else if ($search_field == 'DataLoging') {
                if ($searchValueLower == 'snmp') {
                    $whereClause .= " AND is_snmp LIKE '%1%'";
                } else if ($searchValueLower == 'mqtt') {
                    $whereClause .= " AND is_mqtt LIKE '%1%'";
                } else if ($searchValueLower == 'both') {
                    $whereClause .= " AND is_mqtt LIKE '%1%' AND is_snmp LIKE '%1%' ";
                } else {
                    $whereClause .= " AND is_mqtt LIKE '%0%' AND is_snmp LIKE '%0%' ";
                }
            } else if ($search_field == 'AccessIP') {
                $whereClause .= " AND VpnIpAddress LIKE ?";
                $queryParams[] = '%' . $search_value . '%';
            } else if ($search_field == 'Ip') {
                $whereClause .= " AND IPAddressWAN LIKE ?";
                $queryParams[] = '%' . $search_value . '%';
            } else if ($search_field == 'Indusid') {
                $whereClause .= " AND ServiceId LIKE ?";
                $queryParams[] = '%' . $search_value . '%';
            }
        }

        $countQuery = "SELECT COUNT(id) as total FROM {$this->table} {$whereClause}";
        $this->db->execute($countQuery, $queryParams);
        $totalFiltered = $this->db->find()['total'];

        $sortClause = "ORDER BY {$sort_by} {$sort_order}";
        $limitClause = "LIMIT {$offset}, {$limit}";

        $query = "SELECT {$columns} FROM {$this->table} {$whereClause} {$sortClause} {$limitClause}";

        $this->db->execute($query, $queryParams);
        $data = $this->db->findAll();

        $this->db->execute("SELECT COUNT(id) as total FROM {$this->table}");
        $totalRecords = $this->db->find()['total'];

        $formattedData = [];
        foreach ($data as $row) {
            $status = empty($row['LastCheckIn']) ? -1 : ((time() - $row['LastCheckIn']) > 7200 ? 0 : 1);
            $LastCheckInTime = TimeZoneHelper::convertToTimezone(date('Y-m-d H:i:s', $row['LastCheckIn']), $timezone);

            $rowData = [];
            if ($status == 1) {
                $rowData[] = $offset + 1;
                $rowData[] = "<span  style='color:green;font-size:11px;'>{$row['MacAddress']}</span>";
                $rowData[] = $row['ConfigDeviceId'];
                $rowData[] = $row['ServiceId'];
                $rowData[] = $row['VpnIpAddress'];

                $lanAStatus = "Down";
                if ($row['lan_porta_status'] == 1) {
                    $lanAStatus = "Up";
                    if ($row['is_lana_connected'] == 1) {
                        $lanAStatus .= ", Connected";
                    }
                }
                $rowData[] = $lanAStatus;

                $lanBStatus = "Down";
                if ($row['lan_portb_status'] == 1) {
                    $lanBStatus = "Up";
                    if ($row['is_lanb_connected'] == 1) {
                        $lanBStatus .= ", Connected";
                    }
                }
                $rowData[] = $lanBStatus;

                $rowData[] = ($row['wan_port_status'] == 1) ? "Up" : "Down";

                $DataLogging = '';
                if ($row['is_snmp'] == 1 && $row['is_mqtt'] == 1) {
                    $DataLogging = "SNMP, MQTT";
                } else if ($row['is_snmp'] == 1) {
                    $DataLogging = "SNMP";
                } else if ($row['is_mqtt'] == 1) {
                    $DataLogging = "MQTT";
                }
                $rowData[] = $DataLogging;

                $rowData[] = TimeZoneHelper::convertToTimezone($row['device_port_status'], $timezone);
                $rowData[] = 'actions'; // Placeholder for actions
                $rowData[] = $row['lana_fault_reason'];
                $rowData[] = $row['lanb_fault_reason'];
                $rowData[] = $row['wifi_fault_reason'];
                $rowData[] = $LastCheckInTime;
            } else {
                $rowData[] = $offset + 1;
                $rowData[] = "<span style='color:red;font-size:11px;'>{$row['MacAddress']}</span>";
                $rowData[] = $row['ConfigDeviceId'];
                $rowData[] = $row['ServiceId'];
                $rowData[] = $row['VpnIpAddress'];
                $rowData[] = "";
                $rowData[] = "";
                $rowData[] = "";
                $rowData[] = "";
                $rowData[] = "";
                $rowData[] = "";
                $rowData[] = $row['lana_fault_reason'];
                $rowData[] = $row['lanb_fault_reason'];
                $rowData[] = $row['wifi_fault_reason'];
                $rowData[] = $LastCheckInTime;
            }
            $formattedData[] = $rowData;
        }

        return [
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalFiltered,
            'data' => $formattedData
        ];
    }

    public function getDeviceEvents($params = []) {
        $limit = $params['limit'] ?? 10;
        $offset = $params['offset'] ?? 0;
        $sort_by_index = $params['sort_by'] ?? 0;
        $sort_order = $params['sort_order'] ?? 'desc';
        $mac_address = $params['mac_address'] ?? '';
        $start_date = $params['start_date'] ?? '';
        $end_date = $params['end_date'] ?? '';
        $timezone = $params['timezone'] ?? 'UTC';
        $search_query = $params['search_query'] ?? '';
        $customerId = $params['customerId'] ?? null;

        $datatableColumns = [
            0 => "id",
            1 => "mac_address",
            2 => "device_id",
            3 => "uptime",
            4 => "status",
            5 => "last_checkin",
            6 => "Date",
        ];

        $sort_by = $datatableColumns[$sort_by_index] ?? 'id';
        if (!in_array($sort_by, $datatableColumns)) {
            $sort_by = 'id';
        }

        if (!in_array(strtolower($sort_order), ['asc', 'desc'])) {
            $sort_order = 'desc';
        }

        $columns = 'dsl.id, dsl.mac_address, dsl.device_id, dsl.uptime, dsl.status, dsl.last_checkin, dsl.Date, UNIX_TIMESTAMP(dsl.last_checkin) as LastCheckIn';
        $tableName = 'device_status_log dsl';
        $joins = "JOIN device_info di ON dsl.mac_address = di.MacAddress";

        $whereClause = 'WHERE dsl.mac_address = ?';
        $queryParams = [$mac_address];

        if ($customerId !== null) {
            $whereClause .= ' AND di.CustomerId = ?';
            $queryParams[] = $customerId;
        }

        if (!empty($start_date) && !empty($end_date)) {
            try {
                $endDateObj = new DateTime($end_date);
                $endDateObj->modify('+1 day');
                $end_date_exclusive = $endDateObj->format('Y-m-d');

                $whereClause .= ' AND Date >= ? AND Date < ?';
                $queryParams[] = $start_date;
                $queryParams[] = $end_date_exclusive;
            } catch (Exception $e) {
                // Handle potential DateTime exceptions
            }
        }

        if (!empty($search_query)) {
            $whereClause .= " AND (dsl.mac_address LIKE ? OR dsl.device_id LIKE ? OR dsl.status LIKE ? OR dsl.Date LIKE ?)";
            for ($i = 0; $i < 4; $i++) {
                $queryParams[] = '%' . $search_query . '%';
            }
        }

        $countQuery = "SELECT COUNT(dsl.id) as total FROM {$tableName} {$joins} {$whereClause}";
        $this->db->execute($countQuery, $queryParams);
        $totalFiltered = $this->db->find()['total'];

        $totalRecordsQuery = "SELECT COUNT(dsl.id) as total FROM device_status_log dsl JOIN device_info di ON dsl.mac_address = di.MacAddress WHERE dsl.mac_address = ?";
        $totalRecordsParams = [$mac_address];
        if ($customerId !== null) {
            $totalRecordsQuery .= " AND di.CustomerId = ?";
            $totalRecordsParams[] = $customerId;
        }
        $this->db->execute($totalRecordsQuery, $totalRecordsParams);
        $totalRecords = $this->db->find()['total'];

        $sortClause = "ORDER BY {$sort_by} {$sort_order}";
        $limitClause = "LIMIT {$offset}, {$limit}";

        $query = "SELECT {$columns} FROM {$tableName} {$joins} {$whereClause} {$sortClause} {$limitClause}";

        $this->db->execute($query, $queryParams);
        $data = $this->db->findAll();

        $formattedData = [];
        foreach ($data as $row) {
            $status = $row['status'];
            if ($status == "Up=>Down") {
                $statusLabel = "<span class='label label-danger'><b>$status</b></span>";
            } else if ($status == "Down=>Up") {
                $statusLabel = " <span class='label label-success'><b>$status</b></span>";
            } else {
                $statusLabel = "<span class='label label-warning'><b>$status</b></span>";
            }

            $rowData = [];
            $rowData[] = $offset + 1;
            $rowData[] = $row['mac_address'];
            $rowData[] = $row['device_id'];
            $rowData[] = $statusLabel;
            $rowData[] = $row['uptime'];
            $rowData[] = TimeZoneHelper::convertToTimezone($row['Date'], $timezone);
            $rowData[] = TimeZoneHelper::convertToTimezone($row['last_checkin'], $timezone);

            $formattedData[] = $rowData;
        }

        return [
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalFiltered,
            'data' => $formattedData
        ];
    }

    public function getById($id, $customerId) {
        $whereClause = "WHERE di.id = ?";
        $queryParams = [$id];

        if ($customerId !== null) {
            $whereClause .= " AND di.CustomerId = ?";
            $queryParams[] = $customerId;
        }

        $query = "SELECT di.*, c.CustomerName FROM {$this->table} di LEFT JOIN customer c ON di.CustomerId = c.id {$whereClause}";
        $this->db->execute($query, $queryParams);
        $deviceData = $this->db->find();

        if (!$deviceData) {
            return null;
        }

        // An expert would structure this data cleanly instead of a flat array.
        $structuredData = [
            'configured_info' => [
                'mac_address' => $deviceData['MacAddress'],
                'device_id' => $deviceData['ConfigDeviceId'],
                'device_certificate_md5sum' => $deviceData['DeviceCert'],
                'imei' => $deviceData['ConfigIMEI'],
                'mobile_number' => $deviceData['ConfigMobile'],
                'sim_number' => $deviceData['ConfigSimNum'],
                'firmware_version' => $deviceData['ConfigFirmwareVersion'],
                'serial_number' => $deviceData['SerialNumber'],
            ],
            'hardware_info' => [
                'firmware_version' => $deviceData['FirmwareVersion'],
                'sim_number' => $deviceData['SimNo'],
                'uptime' => $deviceData['Uptime'],
                'imei' => $deviceData['IMEI'],
                'mobile_number' => $deviceData['MobileNo'],
                'disk_free' => $deviceData['DiskFree'],
                'disk_used' => $deviceData['DiskUsed'],
            ],
            'network_info' => [
                'default_wan' => $deviceData['DefaultWan'],
                'ip_address_wan' => $deviceData['IPAddressWAN'],
                'default_network' => $deviceData['DefaultNetwork'],
                'vpn_service' => $deviceData['EnableVPN'],
                'vpn_server' => $deviceData['VPNServer'],
                'vpn_ip_address' => $deviceData['VpnIpAddress'],
                'vpn_port' => $deviceData['VPNPort'],
            ],
            'port_configuration' => [
                'rs232a' => [
                    'status' => $deviceData['RS232AId'],
                    'device_no' => $deviceData['RS232ADeviceNo'],
                    'make' => $deviceData['RS232AMake'],
                    'model' => $deviceData['RS232AModel'],
                    'type' => $deviceData['RS232AType'],
                ],
                'rs232b' => [
                    'status' => $deviceData['RS232BId'],
                    'device_no' => $deviceData['RS232BDeviceNo'],
                    'make' => $deviceData['RS232BMake'],
                    'model' => $deviceData['RS232BModel'],
                    'type' => $deviceData['RS232BType'],
                ],
                // ... and so on for other ports
            ],
            'other_info' => [
                'location_name' => $deviceData['LocationName'],
                'customer_name' => $deviceData['CustomerName'],
                'device_model' => $deviceData['DeviceModel'],
                'created_date' => $deviceData['CreatedDate'],
                'last_checkin' => $deviceData['LastCheckIn'],
            ]
        ];

        return $structuredData;
    }
}
