<?php

namespace Models;

use Core\Database;

class Customer {
    protected $db;

    public function __construct() {
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        $this->ensureSchema();
    }

    /**
     * Automatically ensure all required columns exist in customers table
     */
    public function ensureSchema() {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        \Core\Cache::runSchemaOnce('customers_schema_v1', function () {
            $stmt = $this->db->query("SHOW COLUMNS FROM customers");
            $existingCols = $stmt ? $stmt->fetchAll(\PDO::FETCH_COLUMN) : [];

            $columnsToAdd = [
                'email'            => "ALTER TABLE customers ADD COLUMN email VARCHAR(191) NULL AFTER phone",
                'password'         => "ALTER TABLE customers ADD COLUMN password VARCHAR(255) NULL AFTER email",
                'otp_code'         => "ALTER TABLE customers ADD COLUMN otp_code VARCHAR(10) NULL AFTER address_details",
                'otp_expiry'       => "ALTER TABLE customers ADD COLUMN otp_expiry DATETIME NULL AFTER otp_code",
                'otp_verified'     => "ALTER TABLE customers ADD COLUMN otp_verified TINYINT(1) DEFAULT 0 AFTER otp_expiry",
                'reset_code'       => "ALTER TABLE customers ADD COLUMN reset_code VARCHAR(50) NULL AFTER otp_verified",
                'status'           => "ALTER TABLE customers ADD COLUMN status VARCHAR(20) DEFAULT 'active' AFTER reset_code",
                'remember_token'   => "ALTER TABLE customers ADD COLUMN remember_token VARCHAR(255) NULL AFTER status",
                'agent_user_id'    => "ALTER TABLE customers ADD COLUMN agent_user_id INT NULL AFTER remember_token",
                'is_agent'         => "ALTER TABLE customers ADD COLUMN is_agent TINYINT(1) DEFAULT 0 AFTER agent_user_id",
            ];

            foreach ($columnsToAdd as $col => $alterSql) {
                if (!in_array($col, $existingCols)) {
                    try {
                        $this->db->query($alterSql);
                        $existingCols[] = $col;
                    } catch (\Throwable $e) {
                        // ignore if already added or restricted
                    }
                }
            }
        });
    }

    /**
     * Extract core 11-digit Bangladesh phone number starting with '01'
     * Strips non-digits, country code (+88, 88, 0088), spaces, dashes, converts Bangla digits.
     */
    public static function extractCorePhone($phone): ?string {
        if (empty($phone)) return null;

        $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        $phone = str_replace($bn, $en, (string)$phone);

        $digits = preg_replace('/\D/', '', $phone);
        if (empty($digits)) return null;

        if (str_starts_with($digits, '8801') && strlen($digits) >= 13) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '008801') && strlen($digits) >= 15) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '1') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        if (preg_match('/01[3-9]\d{8}/', $digits, $m)) {
            return $m[0];
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            return $digits;
        }

        return null;
    }

    /**
     * Format phone number with country code (+8801XXXXXXXXX)
     */
    public static function formatWithCountryCode($phone): ?string {
        $core = self::extractCorePhone($phone);
        return $core ? '+88' . $core : null;
    }

    /**
     * Find customer by any phone representation by checking core 11 digits
     */
    public function findByPhone($rawPhone, $excludeId = null): ?array {
        $core = self::extractCorePhone($rawPhone);
        if (!$core) {
            $cleaned = trim((string)$rawPhone);
            if (empty($cleaned)) return null;
            $sql = "SELECT * FROM customers WHERE phone = :p";
            $params = ['p' => $cleaned];
            if ($excludeId) {
                $sql .= " AND id != :exclude_id";
                $params['exclude_id'] = $excludeId;
            }
            $sql .= " LIMIT 1";
            $stmt = $this->db->query($sql, $params);
            return $stmt->fetch() ?: null;
        }

        $withPlus = '+88' . $core;
        $with88   = '88' . $core;
        $likeCore = '%' . $core;

        $sql = "SELECT * FROM customers WHERE (
                    phone = :core 
                    OR phone = :with_plus 
                    OR phone = :with_88 
                    OR phone LIKE :like_core
                    OR REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', '') LIKE :like_clean
                )";
        $params = [
            'core'       => $core,
            'with_plus'  => $withPlus,
            'with_88'    => $with88,
            'like_core'  => $likeCore,
            'like_clean' => '%' . $core,
        ];

        if ($excludeId) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }

        $sql .= " ORDER BY id ASC LIMIT 1";
        $stmt = $this->db->query($sql, $params);
        return $stmt->fetch() ?: null;
    }

    /**
     * Count total orders placed by this customer
     */
    public function getOrderCount($id): int {
        $stmt = $this->db->query("SELECT COUNT(*) as cnt FROM orders WHERE customer_id = :id", ['id' => $id]);
        $row = $stmt->fetch();
        return (int)($row['cnt'] ?? 0);
    }

    public function all($filters = []) {
        $sql = "SELECT customers.*, 
                       areas.name as area_name,
                       zones.name as zone_name,
                       points.name as point_name,
                       (SELECT COUNT(*) FROM orders WHERE orders.customer_id = customers.id) as orders_count
                FROM customers 
                LEFT JOIN areas ON customers.area_id = areas.id
                LEFT JOIN zones ON customers.zone_id = zones.id
                LEFT JOIN points ON customers.point_id = points.id
                WHERE 1=1";
        
        $params = [];
        
        // Search (ID, Name, Phone, Address — distinct placeholders for full PDO compatibility)
        if (!empty($filters['search'])) {
            $rawSearch = trim((string)$filters['search']);
            $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
            $en = ['0','1','2','3','4','5','6','7','8','9'];
            $normSearch = str_replace($bn, $en, $rawSearch);
            $digitsOnly = preg_replace('/\D/', '', $normSearch);

            $searchConds = [
                "customers.unique_code LIKE :s_code",
                "customers.phone LIKE :s_phone",
                "customers.name LIKE :s_name",
                "customers.address_details LIKE :s_addr",
            ];
            $likeVal = "%" . $rawSearch . "%";
            $params['s_code']  = $likeVal;
            $params['s_phone'] = "%" . $normSearch . "%";
            $params['s_name']  = $likeVal;
            $params['s_addr']  = $likeVal;

            if ($digitsOnly !== '' && strlen($digitsOnly) >= 4) {
                $coreDigits = $digitsOnly;
                if (str_starts_with($coreDigits, '8801') && strlen($coreDigits) >= 13) {
                    $coreDigits = substr($coreDigits, 2);
                }
                $searchConds[] = "REPLACE(REPLACE(REPLACE(REPLACE(customers.phone, ' ', ''), '-', ''), '+', ''), '(', '') LIKE :s_phone_digits";
                $params['s_phone_digits'] = "%" . $coreDigits . "%";
            }

            $sql .= " AND (" . implode(' OR ', $searchConds) . ")";
        }

        // Filters
        if (!empty($filters['area_id'])) {
            $sql .= " AND customers.area_id = :area_id";
            $params['area_id'] = $filters['area_id'];
        }
        if (!empty($filters['area_ids']) && is_array($filters['area_ids'])) {
            $cleanAreaIds = array_filter(array_map('intval', $filters['area_ids']));
            if (!empty($cleanAreaIds)) {
                $sql .= " AND customers.area_id IN (" . implode(',', $cleanAreaIds) . ")";
            }
        }
        if (!empty($filters['zone_id'])) {
            $sql .= " AND customers.zone_id = :zone_id";
            $params['zone_id'] = $filters['zone_id'];
        }
        if (!empty($filters['point_id'])) {
            $sql .= " AND customers.point_id = :point_id";
            $params['point_id'] = $filters['point_id'];
        }
        
        $sql .= " ORDER BY customers.id DESC";
        $stmt = $this->db->query($sql, $params);
        return $stmt->fetchAll();
    }

    public function find($id) {
        $stmt = $this->db->query("SELECT * FROM customers WHERE id = :id", ['id' => $id]);
        return $stmt->fetch();
    }

    public function create($data) {
        $unique_code = $this->generateUniqueCode();
        $formattedPhone = self::formatWithCountryCode($data['phone']) ?? trim($data['phone']);
        
        $sql = "INSERT INTO customers (unique_code, name, phone, area_id, zone_id, point_id, address_details, demographics_json, latitude, longitude) 
                VALUES (:unique_code, :name, :phone, :area_id, :zone_id, :point_id, :address_details, :demographics_json, :latitude, :longitude)";
        
        $this->db->query($sql, [
            'unique_code' => $unique_code,
            'name' => $data['name'],
            'phone' => $formattedPhone,
            'area_id' => $data['area_id'],
            'zone_id' => $data['zone_id'] ?? null,
            'point_id' => $data['point_id'] ?? null,
            'address_details' => $data['address_details'] ?? null,
            'demographics_json' => $data['demographics_json'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    private function generateUniqueCode() {
        // Simple unique code generation: SD-{YEAR}-{RAND}
        // e.g., SD-2026-8392
        do {
            $code = 'SD-' . date('Y') . '-' . mt_rand(1000, 9999);
            $stmt = $this->db->query("SELECT id FROM customers WHERE unique_code = :code", ['code' => $code]);
        } while ($stmt->rowCount() > 0);
        
        return $code;
    }

    public function count() {
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM customers");
        return $stmt->fetch()['count'] ?? 0;
    }

    public function update($id, $data) {
        $formattedPhone = self::formatWithCountryCode($data['phone']) ?? trim($data['phone']);
        $sql = "UPDATE customers SET 
                name = :name, 
                phone = :phone, 
                area_id = :area_id, 
                zone_id = :zone_id,
                point_id = :point_id,
                address_details = :address_details, 
                demographics_json = :demographics_json,
                latitude = :latitude,
                longitude = :longitude
                WHERE id = :id";
        
        $this->db->query($sql, [
            'name' => $data['name'],
            'phone' => $formattedPhone,
            'area_id' => $data['area_id'],
            'zone_id' => $data['zone_id'] ?? null,
            'point_id' => $data['point_id'] ?? null,
            'address_details' => $data['address_details'],
            'demographics_json' => $data['demographics_json'],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'id' => $id
        ]);
    }

    public function delete($id) {
        $orderCount = $this->getOrderCount($id);
        if ($orderCount > 0) {
            throw new \Exception("এই গ্রাহকের {$orderCount} টি পূর্বের অর্ডার রয়েছে। অর্ডার ডাটার সুরক্ষার কারণে গ্রাহক মুছে ফেলা সম্ভব নয়।");
        }

        // Clean up any nullable references before deleting customer
        try {
            $this->db->query("UPDATE incomplete_orders SET customer_id = NULL WHERE customer_id = :id", ['id' => $id]);
        } catch (\Throwable $e) {}

        $this->db->query("DELETE FROM customers WHERE id = :id", ['id' => $id]);
    }

    public function updateResetCode($id, $code) {
        $this->db->query("UPDATE customers SET reset_code = :code WHERE id = :id", ['code' => $code, 'id' => $id]);
    }

    /**
     * Check if a customer is flagged as an agent
     */
    public function isCustomerAgent($customerId): bool {
        $stmt = $this->db->query("SELECT is_agent, agent_user_id FROM customers WHERE id = ? LIMIT 1", [(int)$customerId]);
        $row = $stmt->fetch();
        if (!$row) return false;
        if (!empty($row['is_agent'])) return true;
        if (!empty($row['agent_user_id'])) {
            $stmtU = $this->db->query("SELECT id FROM users WHERE id = ? AND role = 'agent' AND status = 'active' LIMIT 1", [$row['agent_user_id']]);
            return (bool)$stmtU->fetch();
        }
        return false;
    }

    /**
     * Convert or designate a customer as a Field Sales Agent
     * Auto-creates or activates user record with role 'agent' and syncs area allocations
     */
    public function makeAgent($customerId, array $areaIds = []): ?array {
        $customerId = (int)$customerId;
        $customer = $this->find($customerId);
        if (!$customer) return null;

        $this->ensureSchema();
        if (class_exists('\\Models\\User')) {
            (new \Models\User())->ensureSchema();
        }

        $corePhone = self::extractCorePhone($customer['phone']) ?? preg_replace('/\D/', '', $customer['phone'] ?? '');
        $username = 'agent_' . ($corePhone ?: $customerId);
        $agentUser = null;

        // 1. Check if linked user already exists
        if (!empty($customer['agent_user_id'])) {
            $stmt = $this->db->query("SELECT * FROM users WHERE id = ? LIMIT 1", [$customer['agent_user_id']]);
            $agentUser = $stmt->fetch();
        }

        // 2. Check by phone or username
        if (!$agentUser && !empty($customer['phone'])) {
            $stmt = $this->db->query(
                "SELECT * FROM users WHERE phone = ? OR phone LIKE ? OR username = ? LIMIT 1",
                [$customer['phone'], '%' . ($corePhone ?: 'NONE') . '%', $username]
            );
            $agentUser = $stmt->fetch();
        }

        $agentPermissions = json_encode(['dashboard', 'orders', 'customers']);

        if ($agentUser) {
            $userId = (int)$agentUser['id'];
            $this->db->query(
                "UPDATE users SET role = 'agent', status = 'active', permissions = ? WHERE id = ?",
                [$agentPermissions, $userId]
            );
            $agentUser['role'] = 'agent';
            $agentUser['status'] = 'active';
        } else {
            // Create brand new agent user
            $password = !empty($customer['password']) ? $customer['password'] : password_hash('123456', PASSWORD_DEFAULT);
            $this->db->query(
                "INSERT INTO users (name, phone, username, password, role, status, permissions) VALUES (?, ?, ?, ?, 'agent', 'active', ?)",
                [$customer['name'], $customer['phone'], $username, $password, $agentPermissions]
            );
            $userId = (int)$this->db->getConnection()->lastInsertId();
            $agentUser = [
                'id' => $userId,
                'name' => $customer['name'],
                'phone' => $customer['phone'],
                'username' => $username,
                'role' => 'agent',
                'status' => 'active',
                'permissions' => $agentPermissions
            ];
        }

        // 3. Mark customer as agent and link user id
        $this->db->query(
            "UPDATE customers SET is_agent = 1, agent_user_id = ? WHERE id = ?",
            [$userId, $customerId]
        );

        // 4. Area allocation
        if (empty($areaIds) && !empty($customer['area_id'])) {
            $areaIds = [(int)$customer['area_id']];
        }

        if (!empty($areaIds)) {
            try {
                if (class_exists('\\Models\\AgentAllocation')) {
                    (new \Models\AgentAllocation())->syncAgentAreas($userId, $areaIds);
                } else {
                    foreach ($areaIds as $aId) {
                        $this->db->query("INSERT IGNORE INTO agent_allocations (user_id, area_id) VALUES (?, ?)", [$userId, (int)$aId]);
                    }
                }
            } catch (\Throwable $e) {
                error_log("makeAgent allocation error: " . $e->getMessage());
            }
        }

        return $agentUser;
    }

    /**
     * Remove or deactivate agent access for a customer
     */
    public function removeAgent($customerId): bool {
        $customerId = (int)$customerId;
        $customer = $this->find($customerId);
        if (!$customer) return false;

        $this->ensureSchema();
        $this->db->query("UPDATE customers SET is_agent = 0 WHERE id = ?", [$customerId]);

        if (!empty($customer['agent_user_id'])) {
            try {
                $this->db->query("UPDATE users SET status = 'inactive' WHERE id = ? AND role = 'agent'", [$customer['agent_user_id']]);
            } catch (\Throwable $e) {}
        }

        return true;
    }
}
