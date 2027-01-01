<?php

namespace Models;

use Core\Database;
use Core\Cache;

class LandingPage
{
    private $db;

    public function __construct()
    {
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        self::ensureSchema($this->db);
    }

    private static function makeDb(): Database
    {
        $config = require __DIR__ . '/../../config/database.php';
        return new Database($config);
    }

    /**
     * Create landing_pages & landing_page_pixel_logs tables once (cached to avoid MySQL DDL metadata locks)
     */
    public static function ensureSchema($db = null): void
    {
        Cache::runSchemaOnce('landing_pages_schema_v1', function () use ($db) {
            $db = $db ?: self::makeDb();
            $pdo = $db->getConnection();

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS landing_pages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255) NOT NULL,
                    slug VARCHAR(160) NOT NULL UNIQUE,
                    product_id INT NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    urgency_text VARCHAR(255) DEFAULT '',
                    countdown_hours INT NOT NULL DEFAULT 4,
                    badge_text VARCHAR(160) DEFAULT '',
                    hero_headline VARCHAR(255) NOT NULL,
                    hero_subheadline TEXT NULL,
                    cta_text VARCHAR(160) DEFAULT 'এখনই অর্ডার করুন',
                    hotline_phone VARCHAR(40) DEFAULT '',
                    hero_images_json LONGTEXT NULL,
                    hero_video_url VARCHAR(500) DEFAULT '',
                    hero_video_thumbnail VARCHAR(500) DEFAULT '',
                    hero_badge_left VARCHAR(100) DEFAULT '✓ ১০০% খাঁটি',
                    hero_badge_right VARCHAR(100) DEFAULT '',
                    selection_mode VARCHAR(20) NOT NULL DEFAULT 'single',
                    variants_json LONGTEXT NULL,
                    cross_sells_json LONGTEXT NULL,
                    benefits_json LONGTEXT NULL,
                    reviews_json LONGTEXT NULL,
                    zone1_name VARCHAR(120) DEFAULT 'চাঁদপুর সদরের মধ্যে',
                    zone1_subtitle VARCHAR(160) DEFAULT 'সকালের মধ্যেই ডেলিভারি',
                    zone1_default_fee DECIMAL(10,2) NOT NULL DEFAULT 40.00,
                    zone2_name VARCHAR(120) DEFAULT 'চাঁদপুর সদরের বাহিরে',
                    zone2_subtitle VARCHAR(160) DEFAULT '২৪ ঘণ্টায় হোম ডেলিভারি',
                    zone2_default_fee DECIMAL(10,2) NOT NULL DEFAULT 80.00,
                    thank_you_title VARCHAR(255) DEFAULT 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!',
                    thank_you_message TEXT NULL,
                    custom_pixel_id VARCHAR(80) DEFAULT '',
                    theme_color VARCHAR(30) DEFAULT 'emerald',
                    views_count INT NOT NULL DEFAULT 0,
                    orders_count INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_lp_active (is_active),
                    INDEX idx_lp_product (product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS landing_page_pixel_logs (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    landing_page_id INT NULL,
                    slug VARCHAR(160) DEFAULT '',
                    event_name VARCHAR(64) NOT NULL,
                    event_id VARCHAR(120) DEFAULT '',
                    pixel_id VARCHAR(80) DEFAULT '',
                    source VARCHAR(32) DEFAULT 'browser+capi',
                    capi_status VARCHAR(32) DEFAULT 'skipped',
                    capi_http_code INT DEFAULT 0,
                    capi_message VARCHAR(255) DEFAULT '',
                    value_amount DECIMAL(12,2) DEFAULT 0.00,
                    order_id INT NULL,
                    custom_data_json TEXT NULL,
                    source_url VARCHAR(500) DEFAULT '',
                    visitor_ip VARCHAR(64) DEFAULT '',
                    user_agent VARCHAR(255) DEFAULT '',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_lp_px_page_date (landing_page_id, created_at),
                    INDEX idx_lp_px_event_date (event_name, created_at),
                    INDEX idx_lp_px_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        });

        // Additive v2 schema: duplicate order guard columns + callback requests table (zero data loss)
        Cache::runSchemaOnce('landing_pages_schema_v2', function () use ($db) {
            $db = $db ?: self::makeDb();
            $pdo = $db->getConnection();

            try {
                $existingCols = $db->query("SHOW COLUMNS FROM landing_pages")->fetchAll(\PDO::FETCH_COLUMN);
                $addCols = [
                    'duplicate_block_hours' => "ALTER TABLE landing_pages ADD COLUMN duplicate_block_hours INT NOT NULL DEFAULT 48 AFTER is_active",
                    'whatsapp_phone'        => "ALTER TABLE landing_pages ADD COLUMN whatsapp_phone VARCHAR(40) DEFAULT '' AFTER hotline_phone",
                    'delivery_notice_text'  => "ALTER TABLE landing_pages ADD COLUMN delivery_notice_text TEXT NULL AFTER thank_you_message",
                ];
                foreach ($addCols as $col => $alterSql) {
                    if (!in_array($col, $existingCols, true)) {
                        try {
                            $pdo->exec($alterSql);
                        } catch (\Throwable $e) {}
                    }
                }
            } catch (\Throwable $e) {}

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS landing_page_callbacks (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    landing_page_id INT NULL,
                    slug VARCHAR(160) DEFAULT '',
                    existing_order_id INT NULL,
                    customer_name VARCHAR(160) NOT NULL,
                    customer_phone VARCHAR(40) NOT NULL,
                    customer_address TEXT NULL,
                    query_note TEXT NULL,
                    status VARCHAR(30) NOT NULL DEFAULT 'pending',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_lpcb_status (status, created_at),
                    INDEX idx_lpcb_lp (landing_page_id, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        });
    }

    /**
     * Extract YouTube Video ID from watch, youtu.be, shorts, embed URLs
     */
    public static function extractYoutubeId(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }
        $url = trim($url);
        $patterns = [
            '/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube\.com\/shorts\/|youtube\.com\/live\/)([A-Za-z0-9_-]{11})/',
            '/[?&]v=([A-Za-z0-9_-]{11})/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $m)) {
                return $m[1];
            }
        }
        return null;
    }

    /**
     * Build YouTube HQ thumbnail URL from a YouTube link
     */
    public static function getYoutubeThumbnail(?string $url): ?string
    {
        $id = self::extractYoutubeId($url);
        return $id ? "https://img.youtube.com/vi/{$id}/hqdefault.jpg" : null;
    }

    /**
     * Sanitize and generate URL-safe slug
     */
    public static function sanitizeSlug(string $rawSlug, ?int $excludeId = null): string
    {
        $slug = strtolower(trim($rawSlug));
        $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug);
        $slug = trim($slug, '-_');
        if ($slug === '' || in_array($slug, ['thank-you', 'place-order', 'admin', 'api'], true)) {
            $slug = 'offer-' . time();
        }

        $db = self::makeDb();
        $baseSlug = $slug;
        $counter = 2;
        while (true) {
            if ($excludeId) {
                $exists = $db->query("SELECT id FROM landing_pages WHERE slug = ? AND id != ? LIMIT 1", [$slug, $excludeId])->fetch();
            } else {
                $exists = $db->query("SELECT id FROM landing_pages WHERE slug = ? LIMIT 1", [$slug])->fetch();
            }
            if (!$exists) {
                break;
            }
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }
        return $slug;
    }

    /**
     * Decode JSON arrays onto a landing page row
     */
    public static function hydrate(?array $row): ?array
    {
        if (!$row) {
            return null;
        }
        $row['hero_images'] = json_decode($row['hero_images_json'] ?? '[]', true) ?: [];
        $row['variants']    = json_decode($row['variants_json'] ?? '[]', true) ?: [];
        $row['cross_sells'] = json_decode($row['cross_sells_json'] ?? '[]', true) ?: [];
        $row['benefits']    = json_decode($row['benefits_json'] ?? '[]', true) ?: [];
        $row['reviews']     = json_decode($row['reviews_json'] ?? '[]', true) ?: [];
        return $row;
    }

    public function all(): array
    {
        $rows = $this->db->query("
            SELECT lp.*, p.name AS product_name, p.image_path AS product_image
            FROM landing_pages lp
            LEFT JOIN products p ON p.id = lp.product_id
            ORDER BY lp.id DESC
        ")->fetchAll();

        return array_map([self::class, 'hydrate'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->db->query("
            SELECT lp.*, p.name AS product_name, p.image_path AS product_image, p.sell_price AS product_sell_price, p.regular_price AS product_regular_price
            FROM landing_pages lp
            LEFT JOIN products p ON p.id = lp.product_id
            WHERE lp.id = ? LIMIT 1
        ", [$id])->fetch();

        return self::hydrate($row ?: null);
    }

    public function findBySlug(string $slug, bool $onlyActive = true): ?array
    {
        $sql = "
            SELECT lp.*, p.name AS product_name, p.image_path AS product_image, p.sell_price AS product_sell_price, p.regular_price AS product_regular_price, p.base_unit AS product_base_unit, p.selling_unit AS product_selling_unit
            FROM landing_pages lp
            LEFT JOIN products p ON p.id = lp.product_id
            WHERE lp.slug = ?
        ";
        if ($onlyActive) {
            $sql .= " AND lp.is_active = 1";
        }
        $sql .= " LIMIT 1";

        $row = $this->db->query($sql, [$slug])->fetch();
        return self::hydrate($row ?: null);
    }

    public function create(array $data): int
    {
        $sql = "
            INSERT INTO landing_pages (
                title, slug, product_id, is_active, duplicate_block_hours, urgency_text, countdown_hours,
                badge_text, hero_headline, hero_subheadline, cta_text, hotline_phone, whatsapp_phone,
                hero_images_json, hero_video_url, hero_video_thumbnail, hero_badge_left, hero_badge_right,
                selection_mode, variants_json, cross_sells_json, benefits_json, reviews_json,
                zone1_name, zone1_subtitle, zone1_default_fee,
                zone2_name, zone2_subtitle, zone2_default_fee,
                thank_you_title, thank_you_message, delivery_notice_text, custom_pixel_id, theme_color
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?, ?
            )
        ";

        $this->db->query($sql, [
            $data['title'],
            $data['slug'],
            !empty($data['product_id']) ? (int)$data['product_id'] : null,
            !empty($data['is_active']) ? 1 : 0,
            isset($data['duplicate_block_hours']) ? (int)$data['duplicate_block_hours'] : 48,
            $data['urgency_text'] ?? '',
            (int)($data['countdown_hours'] ?? 4),
            $data['badge_text'] ?? '',
            $data['hero_headline'],
            $data['hero_subheadline'] ?? '',
            $data['cta_text'] ?? 'এখনই অর্ডার করুন',
            $data['hotline_phone'] ?? '',
            $data['whatsapp_phone'] ?? '',
            json_encode(array_values($data['hero_images'] ?? []), JSON_UNESCAPED_UNICODE),
            $data['hero_video_url'] ?? '',
            $data['hero_video_thumbnail'] ?? '',
            $data['hero_badge_left'] ?? '',
            $data['hero_badge_right'] ?? '',
            in_array($data['selection_mode'] ?? 'single', ['single', 'multi'], true) ? $data['selection_mode'] : 'single',
            json_encode(array_values($data['variants'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['cross_sells'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['benefits'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['reviews'] ?? []), JSON_UNESCAPED_UNICODE),
            $data['zone1_name'] ?? 'চাঁদপুর সদরের মধ্যে',
            $data['zone1_subtitle'] ?? 'সকালের মধ্যেই ডেলিভারি',
            (float)($data['zone1_default_fee'] ?? 40),
            $data['zone2_name'] ?? 'চাঁদপুর সদরের বাহিরে',
            $data['zone2_subtitle'] ?? '২৪ ঘণ্টায় হোম ডেলিভারি',
            (float)($data['zone2_default_fee'] ?? 80),
            $data['thank_you_title'] ?? 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!',
            $data['thank_you_message'] ?? 'আমাদের প্রতিনিধি খুব শীঘ্রই আপনাকে কল করে অর্ডারটি কনফার্ম করবেন।',
            $data['delivery_notice_text'] ?? '',
            $data['custom_pixel_id'] ?? '',
            $data['theme_color'] ?? 'emerald',
        ]);

        Cache::flushBucket('landing_pages');
        return (int)$this->db->getConnection()->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sql = "
            UPDATE landing_pages SET
                title = ?, slug = ?, product_id = ?, is_active = ?, duplicate_block_hours = ?, urgency_text = ?, countdown_hours = ?,
                badge_text = ?, hero_headline = ?, hero_subheadline = ?, cta_text = ?, hotline_phone = ?, whatsapp_phone = ?,
                hero_images_json = ?, hero_video_url = ?, hero_video_thumbnail = ?, hero_badge_left = ?, hero_badge_right = ?,
                selection_mode = ?, variants_json = ?, cross_sells_json = ?, benefits_json = ?, reviews_json = ?,
                zone1_name = ?, zone1_subtitle = ?, zone1_default_fee = ?,
                zone2_name = ?, zone2_subtitle = ?, zone2_default_fee = ?,
                thank_you_title = ?, thank_you_message = ?, delivery_notice_text = ?, custom_pixel_id = ?, theme_color = ?
            WHERE id = ?
        ";

        $this->db->query($sql, [
            $data['title'],
            $data['slug'],
            !empty($data['product_id']) ? (int)$data['product_id'] : null,
            !empty($data['is_active']) ? 1 : 0,
            isset($data['duplicate_block_hours']) ? (int)$data['duplicate_block_hours'] : 48,
            $data['urgency_text'] ?? '',
            (int)($data['countdown_hours'] ?? 4),
            $data['badge_text'] ?? '',
            $data['hero_headline'],
            $data['hero_subheadline'] ?? '',
            $data['cta_text'] ?? 'এখনই অর্ডার করুন',
            $data['hotline_phone'] ?? '',
            $data['whatsapp_phone'] ?? '',
            json_encode(array_values($data['hero_images'] ?? []), JSON_UNESCAPED_UNICODE),
            $data['hero_video_url'] ?? '',
            $data['hero_video_thumbnail'] ?? '',
            $data['hero_badge_left'] ?? '',
            $data['hero_badge_right'] ?? '',
            in_array($data['selection_mode'] ?? 'single', ['single', 'multi'], true) ? $data['selection_mode'] : 'single',
            json_encode(array_values($data['variants'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['cross_sells'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['benefits'] ?? []), JSON_UNESCAPED_UNICODE),
            json_encode(array_values($data['reviews'] ?? []), JSON_UNESCAPED_UNICODE),
            $data['zone1_name'] ?? 'চাঁদপুর সদরের মধ্যে',
            $data['zone1_subtitle'] ?? 'সকালের মধ্যেই ডেলিভারি',
            (float)($data['zone1_default_fee'] ?? 40),
            $data['zone2_name'] ?? 'চাঁদপুর সদরের বাহিরে',
            $data['zone2_subtitle'] ?? '২৪ ঘণ্টায় হোম ডেলিভারি',
            (float)($data['zone2_default_fee'] ?? 80),
            $data['thank_you_title'] ?? 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!',
            $data['thank_you_message'] ?? 'আমাদের প্রতিনিধি খুব শীঘ্রই আপনাকে কল করে অর্ডারটি কনফার্ম করবেন।',
            $data['delivery_notice_text'] ?? '',
            $data['custom_pixel_id'] ?? '',
            $data['theme_color'] ?? 'emerald',
            $id,
        ]);

        Cache::flushBucket('landing_pages');
        return true;
    }

    public function delete(int $id): bool
    {
        $this->db->query("DELETE FROM landing_pages WHERE id = ?", [$id]);
        Cache::flushBucket('landing_pages');
        return true;
    }

    public function toggleStatus(int $id): bool
    {
        $this->db->query("UPDATE landing_pages SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?", [$id]);
        Cache::flushBucket('landing_pages');
        return true;
    }

    public function duplicate(int $id): ?int
    {
        $orig = $this->find($id);
        if (!$orig) {
            return null;
        }
        $orig['title'] = $orig['title'] . ' (কপি)';
        $orig['slug']  = self::sanitizeSlug($orig['slug'] . '-copy');
        $orig['is_active'] = 0;
        return $this->create($orig);
    }

    public function incrementViews(int $id): void
    {
        try {
            $this->db->query("UPDATE landing_pages SET views_count = views_count + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) {
        }
    }

    public function incrementOrders(int $id): void
    {
        try {
            $this->db->query("UPDATE landing_pages SET orders_count = orders_count + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Log every Pixel & CAPI event for Admin Live Tracking Monitor
     */
    public function logPixelEvent(array $data): void
    {
        try {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
            if (strpos($ip, ',') !== false) {
                $ip = trim(explode(',', $ip)[0]);
            }
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);

            $this->db->query("
                INSERT INTO landing_page_pixel_logs (
                    landing_page_id, slug, event_name, event_id, pixel_id,
                    source, capi_status, capi_http_code, capi_message,
                    value_amount, order_id, custom_data_json, source_url,
                    visitor_ip, user_agent
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                !empty($data['landing_page_id']) ? (int)$data['landing_page_id'] : null,
                substr((string)($data['slug'] ?? ''), 0, 160),
                substr((string)($data['event_name'] ?? 'Unknown'), 0, 64),
                substr((string)($data['event_id'] ?? ''), 0, 120),
                substr((string)($data['pixel_id'] ?? ''), 0, 80),
                substr((string)($data['source'] ?? 'browser+capi'), 0, 32),
                substr((string)($data['capi_status'] ?? 'skipped'), 0, 32),
                (int)($data['capi_http_code'] ?? 0),
                substr((string)($data['capi_message'] ?? ''), 0, 255),
                (float)($data['value_amount'] ?? 0),
                !empty($data['order_id']) ? (int)$data['order_id'] : null,
                !empty($data['custom_data']) ? json_encode($data['custom_data'], JSON_UNESCAPED_UNICODE) : null,
                substr((string)($data['source_url'] ?? ''), 0, 500),
                substr($ip, 0, 64),
                $ua,
            ]);
        } catch (\Throwable $e) {
            error_log('LandingPage::logPixelEvent error: ' . $e->getMessage());
        }
    }

    /**
     * Aggregated event counts for Admin Pixel Monitor
     */
    public function getPixelStats(?int $landingPageId = null, int $days = 7): array
    {
        $where = "WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        $params = [$days];
        if ($landingPageId) {
            $where .= " AND landing_page_id = ?";
            $params[] = $landingPageId;
        }

        $rows = $this->db->query("
            SELECT
                event_name,
                COUNT(*) AS total_count,
                SUM(CASE WHEN capi_status = 'success' THEN 1 ELSE 0 END) AS capi_success,
                SUM(CASE WHEN capi_status = 'error' THEN 1 ELSE 0 END) AS capi_error,
                SUM(CASE WHEN capi_status = 'skipped' THEN 1 ELSE 0 END) AS capi_skipped,
                MAX(created_at) AS last_fired_at
            FROM landing_page_pixel_logs
            {$where}
            GROUP BY event_name
        ", $params)->fetchAll();

        $map = [];
        foreach ($rows as $r) {
            $map[$r['event_name']] = $r;
        }
        return $map;
    }

    /**
     * Count total Pixel logs matching current filters (for fast pagination)
     */
    public function countPixelLogs(?int $landingPageId = null, ?string $eventName = null, ?int $days = null): int
    {
        $where = [];
        $params = [];
        if ($days !== null && $days > 0) {
            $where[] = "created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
            $params[] = $days;
        }
        if ($landingPageId) {
            $where[] = "landing_page_id = ?";
            $params[] = $landingPageId;
        }
        if (!empty($eventName)) {
            $where[] = "event_name = ?";
            $params[] = $eventName;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $row = $this->db->query("SELECT COUNT(*) AS cnt FROM landing_page_pixel_logs {$whereSql}", $params)->fetch();
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Paginated Pixel events for Admin live inspection
     */
    public function getRecentPixelLogs(?int $landingPageId = null, ?string $eventName = null, int $limit = 25, int $offset = 0, ?int $days = null): array
    {
        $where = [];
        $params = [];
        if ($days !== null && $days > 0) {
            $where[] = "l.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
            $params[] = $days;
        }
        if ($landingPageId) {
            $where[] = "l.landing_page_id = ?";
            $params[] = $landingPageId;
        }
        if (!empty($eventName)) {
            $where[] = "l.event_name = ?";
            $params[] = $eventName;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $limit  = max(5, min(100, $limit));
        $offset = max(0, $offset);

        return $this->db->query("
            SELECT l.*, lp.title AS landing_page_title
            FROM landing_page_pixel_logs l
            LEFT JOIN landing_pages lp ON lp.id = l.landing_page_id
            {$whereSql}
            ORDER BY l.id DESC
            LIMIT {$limit} OFFSET {$offset}
        ", $params)->fetchAll();
    }

    /**
     * Clear old or all pixel logs
     */
    public function clearPixelLogs(?int $landingPageId = null): void
    {
        if ($landingPageId) {
            $this->db->query("DELETE FROM landing_page_pixel_logs WHERE landing_page_id = ?", [$landingPageId]);
        } else {
            $this->db->query("TRUNCATE TABLE landing_page_pixel_logs");
        }
    }

    /**
     * Check if this customer (by phone) already placed a non-cancelled order for this SAME product / landing page
     * within the last $hours (24h or 48h). Ordering a DIFFERENT product is always allowed!
     */
    public function findRecentOrderForProduct(string $corePhone, int $lpId, ?int $productId, string $slug, int $hours = 48): ?array
    {
        if ($hours <= 0 || $corePhone === '') {
            return null;
        }

        $phoneLike = '%' . $corePhone;
        $slugLike  = '%/lp/' . $slug . '%';

        $productClause = "o.rider_note LIKE ?";
        $params = [$hours, $phoneLike, $phoneLike, $slugLike];

        if ($productId && $productId > 0) {
            $productClause = "(o.rider_note LIKE ? OR EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id = ?))";
            $params[] = $productId;
        }

        $sql = "
            SELECT o.id, o.status, o.total_amount, o.created_at
            FROM orders o
            LEFT JOIN customers c ON c.id = o.customer_id
            WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
              AND LOWER(COALESCE(o.status, 'pending')) NOT IN ('cancelled', 'returned')
              AND (
                  REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(o.contact_number, ''), ' ', ''), '-', ''), '+', ''), '(', '') LIKE ?
                  OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(c.phone, ''), ' ', ''), '-', ''), '+', ''), '(', '') LIKE ?
              )
              AND {$productClause}
            ORDER BY o.id DESC
            LIMIT 1
        ";

        try {
            $row = $this->db->query($sql, $params)->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('findRecentOrderForProduct error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Save customer callback / re-order query submitted from duplicate-order guard card
     */
    public function createCallbackRequest(array $data): int
    {
        $this->db->query("
            INSERT INTO landing_page_callbacks (
                landing_page_id, slug, existing_order_id, customer_name, customer_phone, customer_address, query_note, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ", [
            !empty($data['landing_page_id']) ? (int)$data['landing_page_id'] : null,
            substr((string)($data['slug'] ?? ''), 0, 160),
            !empty($data['existing_order_id']) ? (int)$data['existing_order_id'] : null,
            substr(trim((string)($data['customer_name'] ?? '')), 0, 160),
            substr(trim((string)($data['customer_phone'] ?? '')), 0, 40),
            trim((string)($data['customer_address'] ?? '')),
            trim((string)($data['query_note'] ?? '')),
        ]);
        return (int)$this->db->getConnection()->lastInsertId();
    }

    public function getCallbackRequests(?int $lpId = null, int $limit = 100): array
    {
        $where = $lpId ? 'WHERE cb.landing_page_id = ?' : '';
        $params = $lpId ? [$lpId] : [];
        $limit = max(1, min(300, $limit));
        return $this->db->query("
            SELECT cb.*, lp.title AS landing_page_title
            FROM landing_page_callbacks cb
            LEFT JOIN landing_pages lp ON lp.id = cb.landing_page_id
            {$where}
            ORDER BY cb.id DESC
            LIMIT {$limit}
        ", $params)->fetchAll();
    }

    public function countPendingCallbacks(): int
    {
        try {
            $r = $this->db->query("SELECT COUNT(*) AS cnt FROM landing_page_callbacks WHERE status = 'pending'")->fetch();
            return (int)($r['cnt'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function updateCallbackStatus(int $id, string $status): void
    {
        if (!in_array($status, ['pending', 'called', 'resolved'], true)) {
            return;
        }
        $this->db->query("UPDATE landing_page_callbacks SET status = ? WHERE id = ?", [$status, $id]);
    }

    /**
     * Create a ready-to-test Demo Khejur Ros Landing Page in 1 click
     */
    public function createKhejurRosDemo(): int
    {
        $hotline = '';
        try {
            $hotline = \Models\Setting::get('store_phone') ?: \Models\Setting::get('contact_phone') ?: '01609-448066';
        } catch (\Throwable $e) {
            $hotline = '01609-448066';
        }

        // Try to match an existing product if available
        $firstProd = $this->db->query("SELECT id, name, image_path, sell_price, regular_price FROM products WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY id DESC LIMIT 1")->fetch();
        $crossProds = $this->db->query("SELECT id, name, image_path, sell_price, regular_price FROM products WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY id ASC LIMIT 2")->fetchAll();

        $crossSells = [];
        if (!empty($crossProds)) {
            foreach ($crossProds as $idx => $cp) {
                $p = (float)($cp['sell_price'] ?: 450);
                $r = (float)($cp['regular_price'] ?: ($p + 70));
                if ($r <= $p) $r = $p + 60;
                $crossSells[] = [
                    'product_id'    => (int)$cp['id'],
                    'name'          => $cp['name'],
                    'subtitle'      => 'ক্যাম্পেইন স্পেশাল অ্যাড-অন',
                    'price'         => $p,
                    'regular_price' => $r,
                    'image'         => $cp['image_path'] ?? '',
                ];
            }
        } else {
            $crossSells = [
                [
                    'product_id'    => null,
                    'name'          => 'খেজুরের পাটালি গুড় (১ কেজি)',
                    'subtitle'      => 'রাজশাহীর খাঁটি দানাদার পাটালি',
                    'price'         => 480,
                    'regular_price' => 550,
                    'image'         => '',
                ],
                [
                    'product_id'    => null,
                    'name'          => 'নলেন ঝোলা গুড় (১ কেজি জার)',
                    'subtitle'      => 'ফুড-গ্রেড জারে টাটকা ঝোলা গুড়',
                    'price'         => 450,
                    'regular_price' => 520,
                    'image'         => '',
                ],
            ];
        }

        $demoData = [
            'title'                => 'রাজশাহীর খাঁটি খেজুরের রস (ডেমো ক্যাম্পেইন)',
            'slug'                 => self::sanitizeSlug('khejur-ros'),
            'product_id'           => $firstProd['id'] ?? null,
            'is_active'            => 1,
            'urgency_text'         => '🔥 ৫ লিটারে চাঁদপুর সদরে ফ্রি ডেলিভারি!',
            'countdown_hours'      => 4,
            'badge_text'           => '⭐ ৪.৯ | সরাসরি রাজশাহীর বাগান থেকে',
            'hero_headline'        => 'রাজশাহীর ১০০% খাঁটি ও টাটকা খেজুরের রস',
            'hero_subheadline'     => 'কোনো চিনি বা কেমিক্যাল নয় — ভোরবেলা গাছ থেকে নামিয়ে ফুড-গ্রেড বোতলে সরাসরি আপনার দরজায়।',
            'cta_text'             => 'এখনই অর্ডার করুন',
            'hotline_phone'        => $hotline,
            'hero_images'          => !empty($firstProd['image_path']) ? [$firstProd['image_path']] : [],
            'hero_video_url'       => '',
            'hero_video_thumbnail' => '',
            'hero_badge_left'      => '✓ ১০০% খাঁটি',
            'hero_badge_right'     => '৳১৫০ ছাড়',
            'selection_mode'       => 'single',
            'variants'             => [
                [
                    'label'         => '১ লিটার খেজুরের রস',
                    'subtitle'      => 'ট্রায়াল প্যাক',
                    'base_qty'      => 1,
                    'price'         => 220,
                    'regular_price' => 250,
                    'badge'         => '',
                    'is_default'    => false,
                    'inside_fee'    => 40,
                    'outside_fee'   => 80,
                ],
                [
                    'label'         => '২ লিটার খেজুরের রস',
                    'subtitle'      => 'ছোট ফ্যামিলি প্যাক',
                    'base_qty'      => 2,
                    'price'         => 420,
                    'regular_price' => 480,
                    'badge'         => '৳৬০ ছাড়',
                    'is_default'    => false,
                    'inside_fee'    => 40,
                    'outside_fee'   => 80,
                ],
                [
                    'label'         => '৫ লিটার খেজুরের রস',
                    'subtitle'      => 'সবচেয়ে জনপ্রিয় ফ্যামিলি প্যাক',
                    'base_qty'      => 5,
                    'price'         => 950,
                    'regular_price' => 1100,
                    'badge'         => '⭐ সেরা অফার • সদরে ফ্রি',
                    'is_default'    => true,
                    'inside_fee'    => 0,
                    'outside_fee'   => 50,
                ],
                [
                    'label'         => '১০ লিটার খেজুরের রস',
                    'subtitle'      => 'মেগা সেভার প্যাক',
                    'base_qty'      => 10,
                    'price'         => 1800,
                    'regular_price' => 2200,
                    'badge'         => '🔥 সারা দেশে ফ্রি',
                    'is_default'    => false,
                    'inside_fee'    => 0,
                    'outside_fee'   => 0,
                ],
            ],
            'cross_sells'          => $crossSells,
            'benefits'             => [
                ['icon' => '🌴', 'title' => 'সরাসরি বাগান', 'desc' => 'ভোরের টাটকা রস'],
                ['icon' => '🧪', 'title' => '১০০% কেমিক্যালমুক্ত', 'desc' => 'কোনো চিনি নেই'],
                ['icon' => '❄️', 'title' => 'ফুড-গ্রেড প্যাক', 'desc' => 'ঠান্ডা ও সুরক্ষিত'],
                ['icon' => '🚚', 'title' => 'ফ্রি ডেলিভারি', 'desc' => '৫ লিটারে সদরে ফ্রি'],
            ],
            'reviews'              => [
                [
                    'name'            => 'তানভীর আহমেদ',
                    'location'        => 'চাঁদপুর সদর',
                    'rating'          => 5,
                    'text'            => '৫ লিটার নিয়েছিলাম, একদম গ্রামের আসল টাটকা রসের স্বাদ পেয়েছি! বাসার সবাই খুব পছন্দ করেছে।',
                    'image'           => '',
                    'video_url'       => '',
                    'video_thumbnail' => '',
                ],
                [
                    'name'            => 'সুমাইয়া আক্তার',
                    'location'        => 'নতুন বাজার, চাঁদপুর',
                    'rating'          => 5,
                    'text'            => 'প্যাকেজিং দারুণ ছিল আর সকাল সকাল একদম ঠান্ডা রস হাতে পেয়েছি। ৫ লিটারে ফ্রি ডেলিভারিও পেয়েছি।',
                    'image'           => '',
                    'video_url'       => '',
                    'video_thumbnail' => '',
                ],
                [
                    'name'            => 'মোঃ রফিকুল ইসলাম',
                    'location'        => 'হাজীগঞ্জ, চাঁদপুর',
                    'rating'          => 5,
                    'text'            => 'প্রথমে ১ লিটার টেস্ট করে পরে আবার ৫ লিটার অর্ডার করেছি। সাথে পাটালি গুড়টাও অসাধারণ ছিল।',
                    'image'           => '',
                    'video_url'       => '',
                    'video_thumbnail' => '',
                ],
            ],
            'zone1_name'           => 'চাঁদপুর সদরের মধ্যে',
            'zone1_subtitle'       => 'সকালের মধ্যেই হোম ডেলিভারি',
            'zone1_default_fee'    => 40,
            'zone2_name'           => 'চাঁদপুর সদরের বাহিরে',
            'zone2_subtitle'       => '২৪ ঘণ্টার মধ্যে ডেলিভারি',
            'zone2_default_fee'    => 80,
            'thank_you_title'      => 'জাযাকাল্লাহু খাইরান! আপনার অর্ডারটি সফলভাবে কনফার্ম হয়েছে',
            'thank_you_message'    => 'আমাদের প্রতিনিধি খুব শীঘ্রই আপনার মোবাইল নম্বরে কল করে অর্ডার ও ডেলিভারি সময় নিশ্চিত করবেন। পণ্য হাতে পেয়ে টেস্ট করে টাকা পরিশোধ করবেন।',
            'custom_pixel_id'      => '',
            'theme_color'          => 'emerald',
        ];

        return $this->create($demoData);
    }
}
