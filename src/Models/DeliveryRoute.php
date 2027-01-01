<?php

namespace Models;

use Core\Database;
use Core\Cache;

class DeliveryRoute
{
    protected $db;

    public function __construct()
    {
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        self::ensureSchema($this->db);
    }

    /**
     * Additive, zero-data-loss schema setup for delivery_routes and orders.delivery_route_id
     */
    public static function ensureSchema($db = null): void
    {
        Cache::runSchemaOnce('delivery_routes_schema_v1', function () use ($db) {
            if (!$db) {
                $config = require __DIR__ . '/../../config/database.php';
                $db = new Database($config);
            }
            $pdo = $db->getConnection();

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS delivery_routes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    route_code VARCHAR(40) NOT NULL,
                    name VARCHAR(160) NOT NULL,
                    default_rider_id INT NULL,
                    keywords TEXT NULL,
                    color VARCHAR(30) NOT NULL DEFAULT 'emerald',
                    sort_order INT NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_dr_active (is_active, sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // Add nullable delivery_route_id column to orders ONLY if missing
            try {
                $cols = $db->query("SHOW COLUMNS FROM orders")->fetchAll(\PDO::FETCH_COLUMN);
                if (!in_array('delivery_route_id', $cols, true)) {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_route_id INT NULL AFTER delivery_man_id");
                    try {
                        $pdo->exec("ALTER TABLE orders ADD INDEX idx_orders_route (delivery_route_id)");
                    } catch (\Throwable $e) {}
                }
            } catch (\Throwable $e) {
                error_log('DeliveryRoute::ensureSchema orders alter error: ' . $e->getMessage());
            }
        });
    }

    public function all(bool $onlyActive = false): array
    {
        $where = $onlyActive ? 'WHERE r.is_active = 1' : '';
        return $this->db->query("
            SELECT r.*, u.name AS rider_name, u.phone AS rider_phone
            FROM delivery_routes r
            LEFT JOIN users u ON u.id = r.default_rider_id
            {$where}
            ORDER BY r.sort_order ASC, r.id ASC
        ")->fetchAll();
    }

    public function find(int $id): ?array
    {
        $row = $this->db->query("
            SELECT r.*, u.name AS rider_name, u.phone AS rider_phone
            FROM delivery_routes r
            LEFT JOIN users u ON u.id = r.default_rider_id
            WHERE r.id = ? LIMIT 1
        ", [$id])->fetch();
        return $row ?: null;
    }

    public function save(array $data, ?int $id = null): int
    {
        $code     = trim((string)($data['route_code'] ?? ''));
        $name     = trim((string)($data['name'] ?? ''));
        $riderId  = !empty($data['default_rider_id']) ? (int)$data['default_rider_id'] : null;
        $keywords = trim((string)($data['keywords'] ?? ''));
        $color    = in_array($data['color'] ?? 'emerald', ['emerald', 'blue', 'amber', 'purple', 'rose', 'cyan'], true) ? $data['color'] : 'emerald';
        $sort     = (int)($data['sort_order'] ?? 0);

        if ($code === '') $code = 'রুট';
        if ($name === '') $name = $code;

        if ($id && $id > 0) {
            $this->db->query(
                "UPDATE delivery_routes SET route_code = ?, name = ?, default_rider_id = ?, keywords = ?, color = ?, sort_order = ? WHERE id = ?",
                [$code, $name, $riderId, $keywords, $color, $sort, $id]
            );
            return $id;
        }

        $this->db->query(
            "INSERT INTO delivery_routes (route_code, name, default_rider_id, keywords, color, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)",
            [$code, $name, $riderId, $keywords, $color, $sort]
        );
        return (int)$this->db->getConnection()->lastInsertId();
    }

    public function delete(int $id): void
    {
        // Safe detach: never deletes any order, just clears delivery_route_id
        $this->db->query("UPDATE orders SET delivery_route_id = NULL WHERE delivery_route_id = ?", [$id]);
        $this->db->query("DELETE FROM delivery_routes WHERE id = ?", [$id]);
    }

    /**
     * Create 4 ready-to-edit starter routes for 4 directions around Chandpur
     */
    public function createStarterRoutes(): int
    {
        $existing = $this->all();
        if (!empty($existing)) {
            return count($existing);
        }

        $riders = $this->db->query("SELECT id FROM users WHERE role = 'delivery_man' ORDER BY id ASC")->fetchAll(\PDO::FETCH_COLUMN);

        $starters = [
            [
                'route_code'       => 'রুট ১',
                'name'             => 'চাঁদপুর সদর (শহর ও আশপাশ)',
                'default_rider_id' => $riders[0] ?? null,
                'keywords'         => 'সদর, নতুন বাজার, পুরান বাজার, কালীবাড়ি, মিশন রোড, ওয়্যারলেস, বাবুরহাট, চাঁদপুর শহর, পালবাজার, বিষ্ণুদী, কোর্ট স্টেশন, sadar, chandpur',
                'color'            => 'emerald',
                'sort_order'       => 1,
            ],
            [
                'route_code'       => 'রুট ২',
                'name'             => 'হাজীগঞ্জ ও শাহরাস্তি দিক',
                'default_rider_id' => $riders[1] ?? null,
                'keywords'         => 'হাজীগঞ্জ, শাহরাস্তি, বাকিলা, বলাখাল, দেবপুর, মহামায়া, দোয়াভাঙ্গা, মেহের, hajiganj, shahrasti',
                'color'            => 'blue',
                'sort_order'       => 2,
            ],
            [
                'route_code'       => 'রুট ৩',
                'name'             => 'ফরিদগঞ্জ ও হাইমচর দিক',
                'default_rider_id' => $riders[2] ?? null,
                'keywords'         => 'ফরিদগঞ্জ, হাইমচর, রূপসা, গৃদকালিন্দিয়া, আলগী, চান্দ্রা, গোবিন্দপুর, faridganj, haimchar',
                'color'            => 'amber',
                'sort_order'       => 3,
            ],
            [
                'route_code'       => 'রুট ৪',
                'name'             => 'মতলব উত্তর, দক্ষিণ ও অন্যান্য বাহিরের এলাকা',
                'default_rider_id' => $riders[3] ?? null,
                'keywords'         => 'মতলব, নারায়ণপুর, ছেংগারচর, মুন্সীরহাট, কচুয়া, কুমিল্লা, লাকসাম, matlab, kachua',
                'color'            => 'purple',
                'sort_order'       => 4,
            ],
        ];

        foreach ($starters as $st) {
            $this->save($st);
        }
        return count($starters);
    }

    /**
     * Smart Address Keyword Matcher:
     * Reads order's free-text delivery_address, customer_address, area, zone & notes
     * and returns the best-matching route (longest keyword match wins).
     */
    public static function matchRouteForOrder(array $order, array $routes): ?array
    {
        if (empty($routes)) {
            return null;
        }

        $haystack = mb_strtolower(trim(implode(' ', array_filter([
            (string)($order['delivery_address'] ?? ''),
            (string)($order['customer_address'] ?? ''),
            (string)($order['area_name'] ?? ''),
            (string)($order['zone_name'] ?? ''),
            (string)($order['rider_note'] ?? ''),
            (string)($order['admin_note'] ?? ''),
        ]))), 'UTF-8');

        if ($haystack === '') {
            return null;
        }

        $bestMatch = null;
        $bestLen = 0;

        foreach ($routes as $r) {
            $rawKw = trim((string)($r['keywords'] ?? ''));
            if ($rawKw === '') continue;
            $parts = preg_split('/[,;\n।]+/u', $rawKw);
            foreach ($parts as $kw) {
                $kw = mb_strtolower(trim($kw), 'UTF-8');
                if ($kw === '' || mb_strlen($kw, 'UTF-8') < 2) continue;
                if (mb_strpos($haystack, $kw, 0, 'UTF-8') !== false) {
                    $len = mb_strlen($kw, 'UTF-8');
                    if ($len > $bestLen) {
                        $bestLen = $len;
                        $bestMatch = [
                            'route'           => $r,
                            'matched_keyword' => $kw,
                        ];
                    }
                }
            }
        }

        return $bestMatch;
    }

    /**
     * Assign an order to a Delivery Route (and automatically attach that route's default rider!)
     */
    public function assignOrderToRoute(int $orderId, ?int $routeId, ?int $overrideRiderId = null, bool $markOutForDelivery = false): bool
    {
        $route = $routeId ? $this->find($routeId) : null;
        $riderId = $overrideRiderId ?: ($route && !empty($route['default_rider_id']) ? (int)$route['default_rider_id'] : null);

        $orderModel = new Order();
        if ($route) {
            if ($riderId) {
                $sql = "UPDATE orders SET delivery_route_id = ?, delivery_man_id = ?, updated_at = NOW()";
                $params = [$route['id'], $riderId];
                if ($markOutForDelivery) {
                    $sql .= ", status = 'out_for_delivery'";
                }
                $sql .= " WHERE id = ?";
                $params[] = $orderId;
                $this->db->query($sql, $params);
                $riderLabel = $route['rider_name'] ? " (রাইডার: {$route['rider_name']})" : '';
                $orderModel->addTrackingLog($orderId, $markOutForDelivery ? 'out_for_delivery' : 'dispatch', "🗺️ রুট অ্যাসাইন: {$route['route_code']} - {$route['name']}{$riderLabel}");
            } else {
                $this->db->query("UPDATE orders SET delivery_route_id = ?, updated_at = NOW() WHERE id = ?", [$route['id'], $orderId]);
                $orderModel->addTrackingLog($orderId, 'dispatch', "🗺️ রুট অ্যাসাইন: {$route['route_code']} - {$route['name']}");
            }
        } else {
            $this->db->query("UPDATE orders SET delivery_route_id = NULL, updated_at = NOW() WHERE id = ?", [$orderId]);
        }

        return true;
    }

    /**
     * Fetch all active orders for the Smart Route & Dispatch Board
     */
    public function getActiveDispatchOrders(array $filters = []): array
    {
        $sql = "
            SELECT o.*,
                   c.name AS customer_name,
                   c.phone AS customer_phone,
                   c.address_details AS customer_address,
                   a.name AS area_name,
                   z.name AS zone_name,
                   u.name AS delivery_man_name,
                   dr.route_code AS route_code,
                   dr.name AS route_name,
                   dr.color AS route_color,
                   (SELECT GROUP_CONCAT(CONCAT(COALESCE(NULLIF(oi.unit_title, ''), p.name), ' ×', TRIM(TRAILING '.000' FROM CAST(oi.quantity AS CHAR))) SEPARATOR ', ')
                    FROM order_items oi
                    LEFT JOIN products p ON p.id = oi.product_id
                    WHERE oi.order_id = o.id) AS items_summary
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            LEFT JOIN areas a ON o.area_id = a.id
            LEFT JOIN zones z ON o.zone_id = z.id
            LEFT JOIN users u ON o.delivery_man_id = u.id
            LEFT JOIN delivery_routes dr ON o.delivery_route_id = dr.id
            WHERE LOWER(COALESCE(o.status, 'pending')) NOT IN ('pending', 'delivered', 'cancelled', 'returned')
        ";
        $params = [];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $sql .= " AND LOWER(COALESCE(o.status, 'pending')) = :st";
            $params['st'] = strtolower(trim((string)$filters['status']));
        }

        if (isset($filters['route_id']) && $filters['route_id'] !== '' && $filters['route_id'] !== 'all') {
            if ($filters['route_id'] === 'unassigned') {
                $sql .= " AND o.delivery_route_id IS NULL";
            } else {
                $sql .= " AND o.delivery_route_id = :rid";
                $params['rid'] = (int)$filters['route_id'];
            }
        }

        if (!empty($filters['search'])) {
            $raw = trim((string)$filters['search']);
            $norm = str_replace(['০','১','২','৩','৪','৫','৬','৭','৮','৯'], ['0','1','2','3','4','5','6','7','8','9'], $raw);
            $idOnly = ltrim($norm, '#');
            $conds = [
                "c.name LIKE :q1",
                "c.phone LIKE :q2",
                "o.contact_number LIKE :q3",
                "o.delivery_address LIKE :q4",
                "c.address_details LIKE :q5",
                "a.name LIKE :q6",
            ];
            $params['q1'] = '%' . $raw . '%';
            $params['q2'] = '%' . $norm . '%';
            $params['q3'] = '%' . $norm . '%';
            $params['q4'] = '%' . $raw . '%';
            $params['q5'] = '%' . $raw . '%';
            $params['q6'] = '%' . $raw . '%';
            if (ctype_digit($idOnly) && (int)$idOnly > 0) {
                $conds[] = "o.id = :qid";
                $params['qid'] = (int)$idOnly;
            }
            $sql .= " AND (" . implode(' OR ', $conds) . ")";
        }

        $sql .= " ORDER BY o.id DESC";
        return $this->db->query($sql, $params)->fetchAll();
    }
}
