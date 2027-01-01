<?php

namespace Core;

use Core\Database;

class Auth {
    
    /**
     * Get the logged-in user ID
     */
    public static function id() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Check if a user is logged in
     */
    public static function check() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        return !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
    }

    private static function getDb() {
        static $db = null;
        if ($db === null) {
            $config = require __DIR__ . '/../../config/database.php';
            $db = new Database($config);
        }
        return $db;
    }

    /**
     * Accurately detect if current request is via HTTPS across localhost, reverse proxies, and Cloudflare
     */
    public static function isSecureRequest(): bool {
        return (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    }

    /**
     * Safe cookie domain resolution (treats localhost & IP addresses as host-only)
     */
    public static function getCookieDomain(): string {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $host = explode(':', $host)[0];
        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) || strpos($host, '.') === false) {
            return '';
        }
        return '';
    }

    /**
     * Explicitly send/refresh the PHPSESSID session cookie with 1-year persistent expiration
     */
    public static function sendSessionCookie(): void {
        if (session_status() === PHP_SESSION_ACTIVE && session_id()) {
            $lifetime = 365 * 24 * 60 * 60; // 1 year
            $expires = time() + $lifetime;
            $isSecure = self::isSecureRequest();
            setcookie(session_name(), session_id(), [
                'expires'  => $expires,
                'path'     => '/',
                'domain'   => self::getCookieDomain(),
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /**
     * Refresh the sd_user_remember cookie to roll forward 1 year from now
     */
    public static function refreshUserCookie(string $token): void {
        $expires = time() + (365 * 86400); // 1 year
        $isSecure = self::isSecureRequest();
        setcookie('sd_user_remember', $token, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => self::getCookieDomain(),
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['sd_user_remember'] = $token;
    }

    /**
     * Refresh the sd_cust_remember cookie to roll forward 1 year from now
     */
    public static function refreshCustomerCookie(string $token): void {
        $expires = time() + (365 * 86400); // 1 year
        $isSecure = self::isSecureRequest();
        setcookie('sd_cust_remember', $token, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => self::getCookieDomain(),
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['sd_cust_remember'] = $token;
    }

    /**
     * Persist customer login via secure cookie (1 year duration)
     */
    public static function persistCustomerLogin($customerId): void {
        try {
            $token = bin2hex(random_bytes(32));
            $db = self::getDb();
            try {
                $db->query("UPDATE customers SET remember_token = ? WHERE id = ?", [$token, $customerId]);
            } catch (\Throwable $e) {
                (new \Models\Customer())->ensureSchema();
                $db->query("UPDATE customers SET remember_token = ? WHERE id = ?", [$token, $customerId]);
            }

            self::refreshCustomerCookie($token);
            self::sendSessionCookie();
        } catch (\Throwable $e) {
            error_log("persistCustomerLogin error: " . $e->getMessage());
        }
    }

    /**
     * Clear customer persistent login
     */
    public static function clearCustomerLogin(): void {
        try {
            if (!empty($_SESSION['customer_id'])) {
                $db = self::getDb();
                $db->query("UPDATE customers SET remember_token = NULL WHERE id = ?", [$_SESSION['customer_id']]);
            }
            $isSecure = self::isSecureRequest();
            setcookie('sd_cust_remember', '', [
                'expires'  => time() - 86400,
                'path'     => '/',
                'domain'   => self::getCookieDomain(),
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            unset($_COOKIE['sd_cust_remember']);
        } catch (\Throwable $e) {
            error_log("clearCustomerLogin error: " . $e->getMessage());
        }
    }

    /**
     * Ensure multi-device user_remember_tokens table exists (zero impact on existing users table)
     */
    private static function ensureRememberTokensTable($db): void {
        Cache::runSchemaOnce('user_remember_tokens_v1', function () use ($db) {
            try {
                $db->query("
                    CREATE TABLE IF NOT EXISTS user_remember_tokens (
                        id BIGINT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        token VARCHAR(128) NOT NULL UNIQUE,
                        user_agent VARCHAR(255) DEFAULT '',
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        last_used_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX idx_urt_user (user_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } catch (\Throwable $e) {
                error_log("ensureRememberTokensTable error: " . $e->getMessage());
            }
        });
    }

    /**
     * Persist user (admin / rider / agent / staff) login via secure cookie (1 year duration)
     * Supports multiple simultaneous devices (PC + Mobile + Tablet) without kicking out other sessions!
     */
    public static function persistUserLogin($userId): void {
        try {
            $token = bin2hex(random_bytes(32));
            $db = self::getDb();
            self::ensureRememberTokensTable($db);

            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
            try {
                $db->query(
                    "INSERT INTO user_remember_tokens (user_id, token, user_agent) VALUES (?, ?, ?)",
                    [(int)$userId, $token, $ua]
                );
                // Keep at most 12 recent device tokens per user
                $db->query("
                    DELETE FROM user_remember_tokens
                    WHERE user_id = ? AND id NOT IN (
                        SELECT id FROM (
                            SELECT id FROM user_remember_tokens WHERE user_id = ? ORDER BY last_used_at DESC LIMIT 12
                        ) AS keep_rows
                    )
                ", [(int)$userId, (int)$userId]);
            } catch (\Throwable $e) {
                // Fallback to legacy single column if table unavailable
                try {
                    $db->query("UPDATE users SET remember_token = ? WHERE id = ?", [$token, $userId]);
                } catch (\Throwable $ex) {
                    (new \Models\User())->ensureSchema();
                    $db->query("UPDATE users SET remember_token = ? WHERE id = ?", [$token, $userId]);
                }
            }

            self::refreshUserCookie($token);
            self::sendSessionCookie();
        } catch (\Throwable $e) {
            error_log("persistUserLogin error: " . $e->getMessage());
        }
    }

    /**
     * Clear ONLY current device's persistent login (does NOT log out other devices!)
     */
    public static function clearUserLogin(): void {
        try {
            $db = self::getDb();
            $currentToken = trim((string)($_COOKIE['sd_user_remember'] ?? ''));
            if ($currentToken !== '') {
                try {
                    self::ensureRememberTokensTable($db);
                    $db->query("DELETE FROM user_remember_tokens WHERE token = ?", [$currentToken]);
                } catch (\Throwable $e) {}
                // Also clear legacy column ONLY if it matches this device's token
                if (!empty($_SESSION['user_id'])) {
                    try {
                        $db->query("UPDATE users SET remember_token = NULL WHERE id = ? AND remember_token = ?", [$_SESSION['user_id'], $currentToken]);
                    } catch (\Throwable $e) {}
                }
            }
            $isSecure = self::isSecureRequest();
            setcookie('sd_user_remember', '', [
                'expires'  => time() - 86400,
                'path'     => '/',
                'domain'   => self::getCookieDomain(),
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            unset($_COOKIE['sd_user_remember']);
        } catch (\Throwable $e) {
            error_log("clearUserLogin error: " . $e->getMessage());
        }
    }

    /**
     * Check cookies and restore active session if session expired or browser was reopened
     */
    public static function restoreSessionFromCookie($db = null): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $needCustRestore = empty($_SESSION['customer_id']) && !empty($_COOKIE['sd_cust_remember']);
        $needUserRestore = empty($_SESSION['user_id']) && !empty($_COOKIE['sd_user_remember']);

        // Fast-path: ZERO DB connection needed when no remember-me restore is required!
        if (!$needCustRestore && !$needUserRestore) {
            return;
        }

        $db = $db ?: self::getDb();

        // 1. Restore Customer Session if missing
        if (empty($_SESSION['customer_id']) && !empty($_COOKIE['sd_cust_remember'])) {
            try {
                $token = trim((string)$_COOKIE['sd_cust_remember']);
                if ($token !== '') {
                    $stmt = $db->query("SELECT id, name, phone, email, address_details, status FROM customers WHERE remember_token = ? LIMIT 1", [$token]);
                    $cust = $stmt->fetch();
                    if ($cust && ($cust['status'] ?? 'active') !== 'inactive') {
                        $_SESSION['customer_id'] = (int)$cust['id'];
                        $_SESSION['customer_name'] = $cust['name'];
                        $_SESSION['customer_phone'] = $cust['phone'] ?? '';
                        $_SESSION['customer_email'] = $cust['email'] ?? '';
                        $_SESSION['customer_address'] = $cust['address_details'] ?? '';

                        // Refresh cookie so lifetime rolls forward another 1 year
                        self::refreshCustomerCookie($token);
                        self::sendSessionCookie();
                    } else {
                        self::clearCustomerLogin();
                    }
                }
            } catch (\Throwable $e) {
                try {
                    (new \Models\Customer())->ensureSchema();
                } catch (\Throwable $ex) {}
                error_log("restoreSessionFromCookie customer error: " . $e->getMessage());
            }
        }

        // 2. Restore System User (Admin / Agent / Delivery / Staff) Session if missing
        if (empty($_SESSION['user_id']) && !empty($_COOKIE['sd_user_remember'])) {
            try {
                $token = trim((string)$_COOKIE['sd_user_remember']);
                if ($token !== '') {
                    $u = null;
                    try {
                        self::ensureRememberTokensTable($db);
                        $stmtTok = $db->query("
                            SELECT u.id, u.name, u.username, u.role, u.status
                            FROM user_remember_tokens t
                            INNER JOIN users u ON u.id = t.user_id
                            WHERE t.token = ? LIMIT 1
                        ", [$token]);
                        $u = $stmtTok->fetch() ?: null;
                        if ($u) {
                            $db->query("UPDATE user_remember_tokens SET last_used_at = NOW() WHERE token = ?", [$token]);
                        }
                    } catch (\Throwable $e) {}

                    // Backward-compatible fallback to legacy users.remember_token column
                    if (!$u) {
                        $stmt = $db->query("SELECT id, name, username, role, status FROM users WHERE remember_token = ? LIMIT 1", [$token]);
                        $u = $stmt->fetch() ?: null;
                    }

                    if ($u && ($u['status'] ?? 'active') !== 'inactive') {
                        $_SESSION['user_id'] = (int)$u['id'];
                        $_SESSION['role'] = $u['role'];
                        $_SESSION['name'] = $u['name'];
                        $_SESSION['username'] = $u['username'];
                        $_SESSION['permissions'] = self::userPermissions($u['id']);

                        // Refresh cookie so lifetime rolls forward another 1 year
                        self::refreshUserCookie($token);
                        self::sendSessionCookie();
                    } else {
                        self::clearUserLogin();
                    }
                }
            } catch (\Throwable $e) {
                try {
                    (new \Models\User())->ensureSchema();
                } catch (\Throwable $ex) {}
                error_log("restoreSessionFromCookie user error: " . $e->getMessage());
            }
        }
    }

    /**
     * Get current user role
     */
    public static function role() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        return $_SESSION['role'] ?? null;
    }

    /**
     * Check if current user is Super Admin
     */
    public static function isAdmin() {
        return in_array(self::role(), ['admin', 'super_admin'], true);
    }

    /**
     * Check if current session belongs to an active Field Sales Agent
     */
    public static function isAgent(): bool {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (($_SESSION['role'] ?? '') === 'agent') {
            return true;
        }
        return self::getAgentForCurrentCustomer() !== null;
    }

    /**
     * Get the Agent user record matching the active session (or logged-in customer)
     */
    public static function getAgentForCurrentCustomer(): ?array {
        if (session_status() === PHP_SESSION_NONE) session_start();
        static $agentCache = null;
        static $isResolved = false;

        if ($isResolved) {
            return $agentCache;
        }

        $db = self::getDb();

        // 1. If already logged in as agent in users table
        if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'agent') {
            try {
                $stmt = $db->query("SELECT * FROM users WHERE id = ? AND role = 'agent' AND status = 'active' LIMIT 1", [$_SESSION['user_id']]);
                $agentCache = $stmt->fetch() ?: null;
                $isResolved = true;
                return $agentCache;
            } catch (\Throwable $e) {}
        }

        // 2. If logged in as customer, find linked agent user in users table
        if (!empty($_SESSION['customer_id'])) {
            try {
                $stmtC = $db->query("SELECT id, name, phone, email, agent_user_id, is_agent, area_id, password FROM customers WHERE id = ? LIMIT 1", [$_SESSION['customer_id']]);
                $c = $stmtC->fetch();
                if ($c) {
                    $agentUser = null;
                    if (!empty($c['agent_user_id'])) {
                        $stmtU = $db->query("SELECT * FROM users WHERE id = ? AND role = 'agent' AND status = 'active' LIMIT 1", [$c['agent_user_id']]);
                        $agentUser = $stmtU->fetch();
                    }

                    if (!$agentUser && !empty($c['phone'])) {
                        $rawPhone = $c['phone'];
                        $core = class_exists('\\Models\\Customer') ? \Models\Customer::extractCorePhone($rawPhone) : preg_replace('/\\D/', '', $rawPhone);
                        
                        $sql = "SELECT * FROM users WHERE role = 'agent' AND status = 'active' AND (
                            phone = ? 
                            OR phone = ? 
                            OR phone LIKE ?
                            OR username = ?
                            OR username = ?
                        ) LIMIT 1";

                        $cleanCore = $core ?: 'NONE';
                        $params = [
                            $rawPhone,
                            '0' . $cleanCore,
                            '%' . $cleanCore . '%',
                            'agent_' . $cleanCore,
                            $cleanCore
                        ];

                        $stmtU = $db->query($sql, $params);
                        $agentUser = $stmtU->fetch();
                    }

                    // If customer was marked as is_agent = 1, but no active agent user was found yet, auto-provision it now!
                    if (!$agentUser && !empty($c['is_agent'])) {
                        $custModel = new \Models\Customer();
                        $agentUser = $custModel->makeAgent($c['id'], !empty($c['area_id']) ? [$c['area_id']] : []);
                    }

                    if ($agentUser) {
                        $agentCache = $agentUser;
                        $isResolved = true;

                        // Auto-sync agent session keys so agent portal routes and APIs work seamlessly
                        $_SESSION['user_id'] = (int)$agentUser['id'];
                        $_SESSION['role'] = 'agent';
                        if (empty($_SESSION['username'])) $_SESSION['username'] = $agentUser['username'];
                        if (empty($_SESSION['name'])) $_SESSION['name'] = $agentUser['name'];
                        $_SESSION['permissions'] = self::userPermissions($agentUser['id']);
                        
                        return $agentCache;
                    }
                }
            } catch (\Throwable $e) {
                error_log("Auth::getAgentForCurrentCustomer error: " . $e->getMessage());
            }
        }

        $isResolved = true;
        return null;
    }

    /**
     * Bidirectionally synchronize agent and customer sessions
     */
    public static function syncAgentAndCustomerSessions(): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $db = self::getDb();

        // If agent is logged in, but customer_id is empty, link customer
        if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'agent' && empty($_SESSION['customer_id'])) {
            try {
                $stmt = $db->query("SELECT phone FROM users WHERE id = ? LIMIT 1", [$_SESSION['user_id']]);
                $u = $stmt->fetch();
                if ($u && !empty($u['phone'])) {
                    $custModel = new \Models\Customer();
                    $cust = $custModel->findByPhone($u['phone']);
                    if ($cust) {
                        $_SESSION['customer_id'] = (int)$cust['id'];
                        $_SESSION['customer_name'] = $cust['name'];
                        $_SESSION['customer_phone'] = $cust['phone'];
                        $_SESSION['customer_email'] = $cust['email'] ?? '';
                        $_SESSION['customer_address'] = $cust['address_details'] ?? '';
                        self::persistCustomerLogin($cust['id']);
                    }
                }
            } catch (\Throwable $e) {}
        }

        // If customer is logged in, link agent
        if (!empty($_SESSION['customer_id']) && (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'agent')) {
            self::getAgentForCurrentCustomer();
        }
    }

    /**
     * Retrieve aggregated statistics and assigned areas for current agent
     */
    public static function getCurrentAgentDashboardData(): ?array {
        $agent = self::getAgentForCurrentCustomer();
        if (!$agent) return null;

        $agentId = (int)$agent['id'];
        $db = self::getDb();

        $areas = [];
        try {
            $sql = "SELECT a.id, a.name 
                    FROM agent_allocations aa 
                    JOIN areas a ON aa.area_id = a.id 
                    WHERE aa.user_id = ?
                    ORDER BY a.name ASC";
            $stmt = $db->query($sql, [$agentId]);
            $areas = $stmt ? $stmt->fetchAll() : [];
        } catch (\Throwable $e) {}

        $stats = ['total_orders' => 0, 'total_sales' => 0, 'delivered_orders' => 0];
        $recentOrders = [];
        try {
            if (class_exists('\\Models\\Order')) {
                $orderModel = new \Models\Order();
                $stats = $orderModel->getAgentStats($agentId);
                $recentOrders = $orderModel->getByAgent($agentId, ['limit' => 5]);
            }
        } catch (\Throwable $e) {}

        return [
            'agent' => $agent,
            'areas' => $areas,
            'stats' => $stats,
            'recentOrders' => $recentOrders,
        ];
    }

    /**
     * Check if current user has a specific permission
     * 
     * @param string $permission
     * @return bool
     */
    public static function can($permission) {
        if (!self::check()) {
            return false;
        }

        // Super Admin has all permissions unconditionally
        if (self::isAdmin()) {
            return true;
        }

        $permissions = self::userPermissions();

        // Wildcard permission
        if (in_array('*', $permissions, true)) {
            return true;
        }

        return in_array($permission, $permissions, true);
    }

    /**
     * Get the list of permission keys granted to the current user
     * 
     * @param int|null $userId
     * @return array
     */
    public static function userPermissions($userId = null) {
        if (session_status() === PHP_SESSION_NONE) session_start();

        if ($userId === null) {
            $userId = $_SESSION['user_id'] ?? null;
            if (!$userId) return [];

            // If session already has cached permissions, use it
            if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
                return $_SESSION['permissions'];
            }
        }

        // Fetch from database
        try {
            $config = require __DIR__ . '/../../config/database.php';
            $db = new Database($config);
            $stmt = $db->query("SELECT role, permissions FROM users WHERE id = ?", [$userId]);
            $row = $stmt->fetch();

            if (!$row) return [];

            if ($row['role'] === 'admin') {
                $perms = ['*'];
            } else {
                $perms = json_decode($row['permissions'] ?? '[]', true) ?: [];
                if (empty($perms)) {
                    $perms = self::defaultPermissionsForRole($row['role']);
                }
            }

            if ($userId === ($_SESSION['user_id'] ?? null)) {
                $_SESSION['permissions'] = $perms;
            }

            return $perms;
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Refresh current user's session permissions
     */
    public static function refreshSessionPermissions() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        unset($_SESSION['permissions']);
        return self::userPermissions();
    }

    /**
     * Get sensible default permissions for a system role
     */
    public static function defaultPermissionsForRole($role) {
        switch ($role) {
            case 'admin':
                return ['*'];
            case 'manager':
                return [
                    'dashboard', 'products', 'categories_brands', 'orders',
                    'dispatch', 'delivery_men', 'agents', 'customers', 'vendors_purchases',
                    'locations', 'hr', 'payroll', 'reports', 'notifications'
                ];
            case 'accountant':
                return ['dashboard', 'vendors_purchases', 'payroll', 'reports'];
            case 'agent':
                return ['dashboard', 'orders', 'customers'];
            case 'delivery_man':
                return ['orders'];
            case 'staff':
            default:
                return ['dashboard', 'products', 'orders'];
        }
    }

    /**
     * Master catalog of all permission modules in the system
     */
    public static function allPermissions() {
        return [
            'Core Operations' => [
                'dashboard' => [
                    'label' => 'Dashboard & KPIs',
                    'label_bn' => 'ড্যাশবোর্ড ও সেলস স্ট্যাটাস',
                    'desc' => 'View main analytics, sales graphs, today summary, and order counters',
                    'icon' => 'grid-outline'
                ],
                'orders' => [
                    'label' => 'Orders & POS',
                    'label_bn' => 'অর্ডার ও পজ সেলস',
                    'desc' => 'Manage customer orders, status changes, manual order creation, invoice, POS receipts, and returns',
                    'icon' => 'cart-outline'
                ],
                'dispatch' => [
                    'label' => 'Dispatch Board',
                    'label_bn' => 'ডিসপ্যাচ ও পার্সেল বোর্ড',
                    'desc' => 'Batch parcel dispatching, order packaging checks, and bulk rider assignments',
                    'icon' => 'paper-plane-outline'
                ],
                'customers' => [
                    'label' => 'Customer Management',
                    'label_bn' => 'গ্রাহক ব্যবস্থাপনা',
                    'desc' => 'Customer accounts, purchase history, profile details, and login PIN reset',
                    'icon' => 'people-outline'
                ],
                'agents' => [
                    'label' => 'Field Agents & Order Desk',
                    'label_bn' => 'ফিল্ড এজেন্ট ও এরিয়া নির্ধারণ',
                    'desc' => 'Agent accounts, assign operating union areas, monitor agent performance and orders',
                    'icon' => 'bag-handle-outline'
                ],
            ],
            'Catalog & Inventory' => [
                'products' => [
                    'label' => 'Products & Procurement',
                    'label_bn' => 'পণ্য ও প্রকিউরমেন্ট',
                    'desc' => 'Add/edit products, verification workflow, availability list, procurement list, and bulk CSV import',
                    'icon' => 'cube-outline'
                ],
                'categories_brands' => [
                    'label' => 'Categories & Brands',
                    'label_bn' => 'ক্যাটাগরি ও ব্র্যান্ড',
                    'desc' => 'Create and modify store departments, subcategories, and product brand tags',
                    'icon' => 'pricetags-outline'
                ],
                'vendors_purchases' => [
                    'label' => 'Suppliers & Stock In',
                    'label_bn' => 'সাপ্লায়ার ও স্টক ইন',
                    'desc' => 'Vendor directories, purchase orders, purchase ledger, and supplier payments',
                    'icon' => 'storefront-outline'
                ],
                'locations' => [
                    'label' => 'Locations & Warehouses',
                    'label_bn' => 'ওয়্যারহাউস ও এরিয়া',
                    'desc' => 'Central warehouses, union areas, delivery zones, and neighborhood points',
                    'icon' => 'map-outline'
                ],
            ],
            'Logistics & HR' => [
                'delivery_men' => [
                    'label' => 'Delivery Riders & Logistics',
                    'label_bn' => 'ডেলিভারি রাইডার ও কালেকশন',
                    'desc' => 'Rider accounts, union area allocations, and COD cash collection tracking',
                    'icon' => 'bicycle-outline'
                ],
                'hr' => [
                    'label' => 'HR & Employee Management',
                    'label_bn' => 'এইচআর ও কর্মচারী',
                    'desc' => 'Employee directory, daily attendance register, leave requests, departments, and designations',
                    'icon' => 'briefcase-outline'
                ],
                'payroll' => [
                    'label' => 'Payroll & Salaries',
                    'label_bn' => 'পেরোল ও বেতন',
                    'desc' => 'Monthly payroll sheet calculation, payslip vouchers, and salary disbursements',
                    'icon' => 'wallet-outline'
                ],
            ],
            'Administration & Control' => [
                'reports' => [
                    'label' => 'Reports & Accounts',
                    'label_bn' => 'রিপোর্ট ও হিসাব লেজার',
                    'desc' => 'Stock alert report, detailed sales reports, and ledger account summaries',
                    'icon' => 'bar-chart-outline'
                ],
                'users' => [
                    'label' => 'User & Permission Control',
                    'label_bn' => 'ব্যবহারকারী ও এক্সেস কন্ট্রোল',
                    'desc' => 'Manage system users, passwords, account status, and assign granular feature permissions',
                    'icon' => 'shield-checkmark-outline'
                ],
                'notifications' => [
                    'label' => 'Push Notifications',
                    'label_bn' => 'প্রোমো ও পুশ নোটিফিকেশন',
                    'desc' => 'Manage custom promo push notifications and in-app announcements',
                    'icon' => 'notifications-outline'
                ],
                'settings' => [
                    'label' => 'Store Settings & Config',
                    'label_bn' => 'স্টোর সেটিংস ও কনফিগ',
                    'desc' => 'General store settings, delivery charges, packaging units, and e-commerce rules',
                    'icon' => 'settings-outline'
                ],
                'database_reset' => [
                    'label' => 'Data Cleanup & Reset',
                    'label_bn' => 'ডাটা ক্লিনআপ ও রিসেট',
                    'desc' => 'Selective deletion of orders, products, categories, or staff records with Super Admin protection',
                    'icon' => 'trash-bin-outline'
                ],
            ]
        ];
    }
}
