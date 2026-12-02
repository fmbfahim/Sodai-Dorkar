<?php

namespace Models;

use Core\Database;

class Product {
    protected $db;

    public function __construct() {
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        $this->ensureSchema();
    }

    /**
     * Automatically ensure all required columns exist in products table
     */
    public function ensureSchema() {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        \Core\Cache::runSchemaOnce('products_schema_v1', function () {
            $stmt = $this->db->query("SHOW COLUMNS FROM products");
            $existingCols = $stmt->fetchAll(\PDO::FETCH_COLUMN);

            $columnsToAdd = [
                'vendor_id'           => "ALTER TABLE products ADD COLUMN vendor_id INT UNSIGNED NULL",
                'category_id'         => "ALTER TABLE products ADD COLUMN category_id INT UNSIGNED NULL AFTER vendor_id",
                'brand_id'            => "ALTER TABLE products ADD COLUMN brand_id INT UNSIGNED NULL AFTER category_id",
                'sku'                 => "ALTER TABLE products ADD COLUMN sku VARCHAR(50) NULL AFTER name",
                'description'         => "ALTER TABLE products ADD COLUMN description TEXT NULL AFTER sku",
                'tags'                => "ALTER TABLE products ADD COLUMN tags TEXT NULL AFTER description",
                'buy_price'           => "ALTER TABLE products ADD COLUMN buy_price DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'regular_price'       => "ALTER TABLE products ADD COLUMN regular_price DECIMAL(10,2) NULL AFTER buy_price",
                'discount_type'       => "ALTER TABLE products ADD COLUMN discount_type VARCHAR(20) DEFAULT 'none' AFTER regular_price",
                'discount_value'      => "ALTER TABLE products ADD COLUMN discount_value DECIMAL(10,2) DEFAULT 0.00 AFTER discount_type",
                'sell_price'          => "ALTER TABLE products ADD COLUMN sell_price DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'stock_qty'           => "ALTER TABLE products ADD COLUMN stock_qty DECIMAL(10,3) DEFAULT 0.000",
                'unit_type'           => "ALTER TABLE products ADD COLUMN unit_type VARCHAR(50) DEFAULT 'piece'",
                'base_unit'           => "ALTER TABLE products ADD COLUMN base_unit VARCHAR(30) DEFAULT 'pcs'",
                'purchase_unit'       => "ALTER TABLE products ADD COLUMN purchase_unit VARCHAR(50) NULL",
                'purchase_unit_qty'   => "ALTER TABLE products ADD COLUMN purchase_unit_qty DECIMAL(10,3) DEFAULT 1.000",
                'selling_unit'        => "ALTER TABLE products ADD COLUMN selling_unit VARCHAR(50) NULL",
                'unit_variants_json'  => "ALTER TABLE products ADD COLUMN unit_variants_json LONGTEXT NULL",
                'addons_json'         => "ALTER TABLE products ADD COLUMN addons_json LONGTEXT NULL AFTER unit_variants_json",
                'image_path'          => "ALTER TABLE products ADD COLUMN image_path VARCHAR(255) NULL",
                'is_verified'         => "ALTER TABLE products ADD COLUMN is_verified TINYINT(1) DEFAULT 0",
                'availability_status' => "ALTER TABLE products ADD COLUMN availability_status VARCHAR(30) DEFAULT 'pending'",
                'special_badge'       => "ALTER TABLE products ADD COLUMN special_badge VARCHAR(50) DEFAULT 'none' AFTER availability_status",
                'demand_percentage'   => "ALTER TABLE products ADD COLUMN demand_percentage INT DEFAULT 0",
                'is_deleted'          => "ALTER TABLE products ADD COLUMN is_deleted TINYINT(1) DEFAULT 0",
                'deleted_at'          => "ALTER TABLE products ADD COLUMN deleted_at DATETIME NULL AFTER is_deleted",
                'updated_at'          => "ALTER TABLE products ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
                'price_updated_at'    => "ALTER TABLE products ADD COLUMN price_updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
            ];

            foreach ($columnsToAdd as $col => $alterSql) {
                if (!in_array($col, $existingCols)) {
                    try {
                        $this->db->query($alterSql);
                        $existingCols[] = $col;
                    } catch (\Throwable $e) {
                        error_log("Product::ensureSchema warning for '{$col}': " . $e->getMessage());
                    }
                }
            }

            // Ensure variant offer usage tracking table
            try {
                $this->db->query("CREATE TABLE IF NOT EXISTS variant_offer_usages (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    product_id INT UNSIGNED NOT NULL,
                    variant_title VARCHAR(191) NOT NULL,
                    offer_text VARCHAR(191) NOT NULL,
                    customer_id INT UNSIGNED NULL,
                    phone VARCHAR(30) NULL,
                    order_id INT UNSIGNED NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_product (product_id),
                    INDEX idx_customer (customer_id),
                    INDEX idx_phone (phone),
                    INDEX idx_order (order_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (\Throwable $e) {}
        });
    }

    /**
     * Get products whose price has been updated recently (same day / within 24h) or with active discounts
     */
    public function getRecentPriceChangedProducts($hours = 24) {
        $sql = "SELECT products.*, categories.name as category_name, brands.name as brand_name 
                FROM products
                LEFT JOIN categories ON products.category_id = categories.id
                LEFT JOIN brands ON products.brand_id = brands.id
                WHERE products.is_deleted = 0 
                  AND (
                      (products.price_updated_at IS NOT NULL AND products.price_updated_at >= NOW() - INTERVAL :hours HOUR)
                      OR (products.updated_at >= NOW() - INTERVAL :hours HOUR)
                      OR (products.created_at >= NOW() - INTERVAL :hours HOUR)
                      OR (products.regular_price > products.sell_price)
                  )
                ORDER BY products.price_updated_at DESC, products.updated_at DESC, products.id DESC
                LIMIT 50";
        try {
            $stmt = $this->db->query($sql, ['hours' => $hours]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            // Fallback if columns not yet active
            return $this->all(['limit' => 50]);
        }
    }

    private function buildFilterConditions($filters = []) {
        $sql = "";
        $params = [];

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $words = preg_split('/\s+/', $search);
            $searchClauses = [];
            foreach ($words as $w) {
                if (mb_strlen($w) > 0) {
                    $term = '%' . $w . '%';
                    $searchClauses[] = "(products.name LIKE ? OR products.sku LIKE ? OR products.description LIKE ? OR products.tags LIKE ? OR vendors.name LIKE ? OR categories.name LIKE ?)";
                    $params[] = $term;
                    $params[] = $term;
                    $params[] = $term;
                    $params[] = $term;
                    $params[] = $term;
                    $params[] = $term;
                }
            }
            if (!empty($searchClauses)) {
                $sql .= " AND (" . implode(" AND ", $searchClauses) . ")";
            }
        }

        if (!empty($filters['category_id'])) {
            $catId = intval($filters['category_id']);
            $catIds = [$catId];
            try {
                $stmt = $this->db->query("SELECT id, parent_id FROM categories");
                $allCats = $stmt->fetchAll();
                $added = true;
                while ($added) {
                    $added = false;
                    foreach ($allCats as $c) {
                        $cId = (int)$c['id'];
                        $pId = !empty($c['parent_id']) ? (int)$c['parent_id'] : 0;
                        if (in_array($pId, $catIds, true) && !in_array($cId, $catIds, true)) {
                            $catIds[] = $cId;
                            $added = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log("Failed resolving category hierarchy: " . $e->getMessage());
            }

            $placeholders = implode(',', array_fill(0, count($catIds), '?'));
            $sql .= " AND products.category_id IN ({$placeholders})";
            foreach ($catIds as $cid) {
                $params[] = $cid;
            }
        }

        if (!empty($filters['vendor_id'])) {
            if ($filters['vendor_id'] === 'none') {
                $sql .= " AND (products.vendor_id IS NULL OR products.vendor_id = 0)";
            } else {
                $sql .= " AND products.vendor_id = ?";
                $params[] = intval($filters['vendor_id']);
            }
        }

        if (!empty($filters['stock_status'])) {
            switch ($filters['stock_status']) {
                case 'in_stock':
                    $sql .= " AND COALESCE(products.stock_qty, 0) >= 10";
                    break;
                case 'low_stock':
                    $sql .= " AND products.stock_qty > 0 AND products.stock_qty < 10";
                    break;
                case 'out_of_stock':
                    $sql .= " AND (products.stock_qty IS NULL OR products.stock_qty <= 0)";
                    break;
            }
        }

        if (!empty($filters['availability_status'])) {
            if (is_array($filters['availability_status'])) {
                $placeholders = implode(',', array_fill(0, count($filters['availability_status']), '?'));
                $sql .= " AND products.availability_status IN ({$placeholders}) AND (products.is_deleted = 0 OR products.is_deleted IS NULL)";
                foreach ($filters['availability_status'] as $av) {
                    $params[] = $av;
                }
            } elseif ($filters['availability_status'] === 'archived') {
                $sql .= " AND (products.is_deleted = 1 OR products.availability_status = 'archived')";
            } elseif ($filters['availability_status'] === 'pending') {
                $sql .= " AND (products.availability_status = 'pending' OR products.availability_status IS NULL OR products.availability_status = '') AND (products.is_deleted = 0 OR products.is_deleted IS NULL) AND (products.availability_status != 'archived' OR products.availability_status IS NULL)";
            } elseif ($filters['availability_status'] === 'in_stock') {
                $sql .= " AND products.availability_status = 'in_stock' AND (products.is_deleted = 0 OR products.is_deleted IS NULL)";
            } elseif ($filters['availability_status'] === 'out_of_stock') {
                $sql .= " AND products.availability_status = 'out_of_stock' AND (products.is_deleted = 0 OR products.is_deleted IS NULL)";
            } else {
                $sql .= " AND products.availability_status = ? AND (products.is_deleted = 0 OR products.is_deleted IS NULL)";
                $params[] = $filters['availability_status'];
            }
        } else {
            if (empty($filters['show_deleted'])) {
                $sql .= " AND (products.is_deleted = 0 OR products.is_deleted IS NULL) AND (products.availability_status != 'archived' OR products.availability_status IS NULL)";
            }
        }

        if (isset($filters['is_verified']) && $filters['is_verified'] !== '') {
            $sql .= " AND products.is_verified = ?";
            $params[] = intval($filters['is_verified']);
        }

        return [$sql, $params];
    }

    public function count($filters = []) {
        list($whereSql, $params) = $this->buildFilterConditions($filters);
        $sql = "SELECT COUNT(*) as total 
                FROM products 
                LEFT JOIN vendors ON products.vendor_id = vendors.id 
                LEFT JOIN categories ON products.category_id = categories.id 
                LEFT JOIN brands ON products.brand_id = brands.id 
                WHERE 1=1" . $whereSql;
        $row = $this->db->query($sql, $params)->fetch();
        return (int)($row['total'] ?? 0);
    }

    public function all($filters = [], $limit = null, $offset = null) {
        list($whereSql, $params) = $this->buildFilterConditions($filters);
        $sql = "SELECT products.*, vendors.name as vendor_name, categories.name as category_name, brands.name as brand_name 
                FROM products 
                LEFT JOIN vendors ON products.vendor_id = vendors.id 
                LEFT JOIN categories ON products.category_id = categories.id
                LEFT JOIN brands ON products.brand_id = brands.id
                WHERE 1=1" . $whereSql . " ORDER BY products.id DESC";

        if ($limit !== null) {
            $sql .= " LIMIT " . intval($limit);
            if ($offset !== null) {
                $sql .= " OFFSET " . intval($offset);
            }
        }
        return $this->db->query($sql, $params)->fetchAll();
    }

    public function findBySku($sku) {
        $sku = trim($sku);
        if (empty($sku)) return false;
        $stmt = $this->db->query("SELECT * FROM products WHERE sku = ? AND (is_deleted = 0 OR is_deleted IS NULL) LIMIT 1", [$sku]);
        return $stmt->fetch();
    }

    public function findByName($name) {
        $name = trim($name);
        if (empty($name)) return false;
        $stmt = $this->db->query("SELECT * FROM products WHERE LOWER(TRIM(name)) = LOWER(?) AND (is_deleted = 0 OR is_deleted IS NULL) LIMIT 1", [$name]);
        return $stmt->fetch();
    }

    public function findExisting($sku, $name) {
        if (!empty($sku)) {
            $found = $this->findBySku($sku);
            if ($found) return $found;
        }
        if (!empty($name)) {
            return $this->findByName($name);
        }
        return false;
    }

    public function updateStockAndPrices($id, $data) {
        $stmt = $this->db->query("SHOW COLUMNS FROM products");
        $existingCols = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $setParts = [
            'buy_price = :buy_price',
            'regular_price = :regular_price',
            'discount_type = :discount_type',
            'discount_value = :discount_value',
            'sell_price = :sell_price',
            'stock_qty = :stock_qty'
        ];
        $params = [
            'buy_price' => $data['buy_price'] ?? 0,
            'regular_price' => !empty($data['regular_price']) ? floatval($data['regular_price']) : null,
            'discount_type' => $data['discount_type'] ?? 'none',
            'discount_value' => floatval($data['discount_value'] ?? 0),
            'sell_price' => $data['sell_price'] ?? 0,
            'stock_qty' => $data['stock_qty'] ?? 0,
            'id' => $id
        ];

        $optional = ['vendor_id', 'category_id', 'brand_id', 'unit_type', 'base_unit'];
        foreach ($optional as $col) {
            if (isset($data[$col]) && in_array($col, $existingCols)) {
                $setParts[] = "{$col} = :{$col}";
                $params[$col] = $data[$col];
            }
        }

        $sql = "UPDATE products SET " . implode(", ", $setParts) . " WHERE id = :id";
        $res = $this->db->query($sql, $params);
        \Core\Cache::flushBucket('catalog');
        \Core\Cache::flushBucket('categories');
        return $res;
    }

    public function create($data) {
        $this->ensureSchema();

        $stmt = $this->db->query("SHOW COLUMNS FROM products");
        $existingCols = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        // Sanitize SKU to prevent duplicate '' unique constraint violation
        if (isset($data['sku'])) {
            $skuVal = trim($data['sku']);
            $data['sku'] = ($skuVal !== '') ? $skuVal : null;
        }

        $fields = [
            'name'                => $data['name'] ?? '',
            'sku'                 => $data['sku'] ?? null,
            'description'         => $data['description'] ?? '',
            'tags'                => $data['tags'] ?? null,
            'buy_price'           => $data['buy_price'] ?? 0,
            'regular_price'       => !empty($data['regular_price']) ? floatval($data['regular_price']) : null,
            'discount_type'       => $data['discount_type'] ?? 'none',
            'discount_value'      => floatval($data['discount_value'] ?? 0),
            'sell_price'          => $data['sell_price'] ?? 0,
            'stock_qty'           => $data['stock_qty'] ?? 0,
            'vendor_id'           => !empty($data['vendor_id']) ? $data['vendor_id'] : null,
            'category_id'         => !empty($data['category_id']) ? $data['category_id'] : null,
            'brand_id'            => !empty($data['brand_id']) ? $data['brand_id'] : null,
            'image_path'          => $data['image_path'] ?? null,
            'unit_type'           => $data['unit_type'] ?? 'piece',
            'base_unit'           => $data['base_unit'] ?? 'pcs',
            'purchase_unit'       => $data['purchase_unit'] ?? null,
            'purchase_unit_qty'   => !empty($data['purchase_unit_qty']) ? $data['purchase_unit_qty'] : 1.000,
            'selling_unit'        => $data['selling_unit'] ?? null,
            'unit_variants_json'  => !empty($data['unit_variants_json']) ? $data['unit_variants_json'] : null,
            'addons_json'         => !empty($data['addons_json']) ? $data['addons_json'] : null,
            'is_verified'         => $data['is_verified'] ?? 0,
            'availability_status' => $data['availability_status'] ?? 'pending',
            'special_badge'       => !empty($data['special_badge']) ? $data['special_badge'] : 'none',
            'demand_percentage'   => $data['demand_percentage'] ?? 0
        ];

        $insertCols = [];
        $placeholders = [];
        $params = [];

        foreach ($fields as $col => $val) {
            if (in_array($col, $existingCols)) {
                $insertCols[] = $col;
                $placeholders[] = ":{$col}";
                $params[$col] = $val;
            }
        }

        if (empty($insertCols)) {
            return false;
        }

        $sql = "INSERT INTO products (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $placeholders) . ")";
        $this->db->query($sql, $params);
        $newId = $this->db->lastInsertId();
        \Core\Cache::flushBucket('catalog');
        \Core\Cache::flushBucket('categories');
        return $newId;
    }

    public function find($id) {
        $stmt = $this->db->query("SELECT * FROM products WHERE id = :id", ['id' => $id]);
        return $stmt->fetch();
    }

    public function duplicate($id) {
        $id = intval($id);
        $product = $this->find($id);
        if (!$product) {
            return false;
        }

        // Generate clean unique SKU for the duplicate
        $originalSku = trim($product['sku'] ?? '');
        $newSku = null;
        if (!empty($originalSku)) {
            $baseSku = preg_replace('/-copy(-\d+)?$/i', '', $originalSku);
            $candidateSku = $baseSku . '-copy-' . rand(100, 999);
            while ($this->findBySku($candidateSku)) {
                $candidateSku = $baseSku . '-copy-' . rand(1000, 9999);
            }
            $newSku = $candidateSku;
        } else {
            $candidateSku = 'SKU-' . date('ymd') . '-' . rand(100, 999);
            while ($this->findBySku($candidateSku)) {
                $candidateSku = 'SKU-' . date('ymd') . '-' . rand(1000, 9999);
            }
            $newSku = $candidateSku;
        }

        $cloneData = [
            'name'                => $product['name'] . ' (কপি)',
            'sku'                 => $newSku,
            'description'         => $product['description'] ?? '',
            'tags'                => $product['tags'] ?? null,
            'buy_price'           => $product['buy_price'] ?? 0,
            'regular_price'       => !empty($product['regular_price']) ? floatval($product['regular_price']) : null,
            'discount_type'       => $product['discount_type'] ?? 'none',
            'discount_value'      => floatval($product['discount_value'] ?? 0),
            'sell_price'          => $product['sell_price'] ?? 0,
            'stock_qty'           => 0,
            'vendor_id'           => !empty($product['vendor_id']) ? $product['vendor_id'] : null,
            'category_id'         => !empty($product['category_id']) ? $product['category_id'] : null,
            'brand_id'            => !empty($product['brand_id']) ? $product['brand_id'] : null,
            'image_path'          => $product['image_path'] ?? null,
            'unit_type'           => $product['unit_type'] ?? 'piece',
            'base_unit'           => $product['base_unit'] ?? 'pcs',
            'purchase_unit'       => $product['purchase_unit'] ?? null,
            'purchase_unit_qty'   => !empty($product['purchase_unit_qty']) ? $product['purchase_unit_qty'] : 1.000,
            'selling_unit'        => $product['selling_unit'] ?? null,
            'unit_variants_json'  => !empty($product['unit_variants_json']) ? $product['unit_variants_json'] : null,
            'addons_json'         => !empty($product['addons_json']) ? $product['addons_json'] : null,
            'is_verified'         => 0,
            'availability_status' => 'pending',
            'special_badge'       => $product['special_badge'] ?? 'none',
            'demand_percentage'   => 0
        ];

        return $this->create($cloneData);
    }

    public function update($id, $data) {
        $this->ensureSchema();

        $stmt = $this->db->query("SHOW COLUMNS FROM products");
        $existingCols = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        // Sanitize SKU to prevent duplicate '' unique constraint violation
        if (isset($data['sku'])) {
            $skuVal = trim($data['sku']);
            $data['sku'] = ($skuVal !== '') ? $skuVal : null;
        }

        $fields = [
            'name'                => $data['name'] ?? '',
            'sku'                 => $data['sku'] ?? null,
            'description'         => $data['description'] ?? '',
            'tags'                => $data['tags'] ?? null,
            'buy_price'           => $data['buy_price'] ?? 0,
            'regular_price'       => !empty($data['regular_price']) ? floatval($data['regular_price']) : null,
            'discount_type'       => $data['discount_type'] ?? 'none',
            'discount_value'      => floatval($data['discount_value'] ?? 0),
            'sell_price'          => $data['sell_price'] ?? 0,
            'stock_qty'           => $data['stock_qty'] ?? 0,
            'vendor_id'           => !empty($data['vendor_id']) ? $data['vendor_id'] : null,
            'category_id'         => !empty($data['category_id']) ? $data['category_id'] : null,
            'brand_id'            => !empty($data['brand_id']) ? $data['brand_id'] : null,
            'unit_type'           => $data['unit_type'] ?? 'piece',
            'base_unit'           => $data['base_unit'] ?? 'pcs',
            'purchase_unit'       => $data['purchase_unit'] ?? null,
            'purchase_unit_qty'   => !empty($data['purchase_unit_qty']) ? $data['purchase_unit_qty'] : 1.000,
            'selling_unit'        => $data['selling_unit'] ?? null,
            'unit_variants_json'  => !empty($data['unit_variants_json']) ? $data['unit_variants_json'] : null,
            'addons_json'         => !empty($data['addons_json']) ? $data['addons_json'] : null,
            'special_badge'       => $data['special_badge'] ?? 'none',
        ];

        if (isset($data['image_path'])) {
            $fields['image_path'] = $data['image_path'];
        }
        if (array_key_exists('is_verified', $data)) {
            $fields['is_verified'] = $data['is_verified'];
        }
        if (array_key_exists('availability_status', $data)) {
            $fields['availability_status'] = $data['availability_status'];
        }
        if (array_key_exists('demand_percentage', $data)) {
            $fields['demand_percentage'] = $data['demand_percentage'];
        }
        if (array_key_exists('addons_json', $data)) {
            $fields['addons_json'] = !empty($data['addons_json']) ? $data['addons_json'] : null;
        }
        if (array_key_exists('special_badge', $data)) {
            $fields['special_badge'] = $data['special_badge'];
        }

        $setParts = [];
        $params = ['id' => $id];

        foreach ($fields as $col => $val) {
            if (in_array($col, $existingCols)) {
                $setParts[] = "{$col} = :{$col}";
                $params[$col] = $val;
            }
        }

        if (empty($setParts)) {
            return false;
        }

        $sql = "UPDATE products SET " . implode(", ", $setParts) . " WHERE id = :id";
        $res = $this->db->query($sql, $params);
        \Core\Cache::flushBucket('catalog');
        \Core\Cache::flushBucket('categories');
        return $res;
    }

    public function delete($id) {
        $id = intval($id);
        $this->ensureSchema();

        $stmt = $this->db->query("SELECT * FROM products WHERE id = ?", [$id]);
        $product = $stmt->fetch();
        if (!$product) {
            return false;
        }

        // 1. Check if product is referenced in order_items
        $hasReferences = false;
        try {
            $stmtOrder = $this->db->query("SELECT COUNT(*) FROM order_items WHERE product_id = ?", [$id]);
            if (intval($stmtOrder->fetchColumn()) > 0) {
                $hasReferences = true;
            }
        } catch (\Throwable $e) {}

        // 2. Check if product is referenced in purchase_items
        if (!$hasReferences) {
            try {
                $stmtPurchase = $this->db->query("SELECT COUNT(*) FROM purchase_items WHERE product_id = ?", [$id]);
                if (intval($stmtPurchase->fetchColumn()) > 0) {
                    $hasReferences = true;
                }
            } catch (\Throwable $e) {}
        }

        // 3. If referenced in orders or purchases, safely soft-delete / archive
        if ($hasReferences) {
            return $this->softDelete($id, $product);
        }

        // 4. If no references, attempt hard delete. If foreign key constraint is encountered, fallback to softDelete
        try {
            $this->db->query("DELETE FROM products WHERE id = :id", ['id' => $id]);
            \Core\Cache::flushBucket('catalog');
            \Core\Cache::flushBucket('categories');
            return 'deleted';
        } catch (\Throwable $e) {
            return $this->softDelete($id, $product);
        }
    }

    public function softDelete($id, $product = null) {
        $id = intval($id);
        $this->ensureSchema();
        if (!$product) {
            $stmt = $this->db->query("SELECT * FROM products WHERE id = ?", [$id]);
            $product = $stmt->fetch();
        }

        // To prevent future SKU collision when creating a new product with the same SKU
        $archivedSku = !empty($product['sku']) ? $product['sku'] . '_del_' . time() : null;

        $this->db->query(
            "UPDATE products 
             SET is_deleted = 1, 
                 deleted_at = NOW(), 
                 availability_status = 'archived', 
                 stock_qty = 0, 
                 sku = :sku 
             WHERE id = :id",
            [
                'sku' => $archivedSku,
                'id'  => $id
            ]
        );
        \Core\Cache::flushBucket('catalog');
        \Core\Cache::flushBucket('categories');

        return 'archived';
    }

    public function restore($id) {
        $id = intval($id);
        $this->ensureSchema();
        
        $stmt = $this->db->query("SELECT * FROM products WHERE id = ?", [$id]);
        $product = $stmt->fetch();
        if (!$product) return false;

        $cleanSku = $product['sku'];
        if (!empty($cleanSku) && strpos($cleanSku, '_del_') !== false) {
            $candidateSku = preg_replace('/_del_\d+$/', '', $cleanSku);
            $skuCheck = $this->db->query("SELECT id FROM products WHERE sku = ? AND id != ?", [$candidateSku, $id])->fetch();
            if (!$skuCheck) {
                $cleanSku = $candidateSku;
            }
        }

        $this->db->query(
            "UPDATE products 
             SET is_deleted = 0, 
                 deleted_at = NULL, 
                 availability_status = 'pending', 
                 sku = :sku 
             WHERE id = :id", 
            [
                'sku' => $cleanSku,
                'id'  => $id
            ]
        );
        \Core\Cache::flushBucket('catalog');
        \Core\Cache::flushBucket('categories');
        return true;
    }

    /**
     * Helper to format stock display in base unit and bulk package unit (e.g. 450 kg / 9 বস্তা)
     */
    public static function formatStockDisplay($product) {
        $stock = floatval($product['stock_qty'] ?? 0);
        $baseUnit = $product['base_unit'] ?? 'pcs';
        $purchaseUnit = $product['purchase_unit'] ?? '';
        $purchaseQty = floatval($product['purchase_unit_qty'] ?? 1);

        // Format decimal nicely: 45.000 -> 45, 45.500 -> 45.5
        $formattedStock = (floor($stock) == $stock) ? number_format($stock, 0) : rtrim(rtrim(number_format($stock, 3), '0'), '.');
        $display = $formattedStock . ' ' . $baseUnit;

        if (!empty($purchaseUnit) && $purchaseQty > 1 && $stock >= $purchaseQty) {
            $bulkCount = floor($stock / $purchaseQty);
            $remainder = fmod($stock, $purchaseQty);
            if ($remainder == 0) {
                $display .= " ({$bulkCount} {$purchaseUnit})";
            } else {
                $remFormatted = (floor($remainder) == $remainder) ? number_format($remainder, 0) : rtrim(rtrim(number_format($remainder, 2), '0'), '.');
                $display .= " ({$bulkCount} {$purchaseUnit} + {$remFormatted} {$baseUnit})";
            }
        }

        return $display;
    }

    /**
     * Helper to format price display.
     * Whole numbers: no decimals (e.g. 25 -> "25")
     * Decimals: 2 decimal places (e.g. 12.50 -> "12.50")
     */
    public static function formatPrice($price) {
        $val = floatval($price);
        if (floor($val) == $val) {
            return number_format($val, 0);
        }
        return number_format($val, 2);
    }

    public static function hasDiscount($product) {
        $regular = floatval($product['regular_price'] ?? 0);
        $sell = floatval($product['sell_price'] ?? 0);
        return ($regular > $sell && $sell > 0);
    }

    public static function getDiscountPercent($product) {
        $regular = floatval($product['regular_price'] ?? 0);
        $sell = floatval($product['sell_price'] ?? 0);
        if ($regular > $sell && $regular > 0) {
            return round((($regular - $sell) / $regular) * 100);
        }
        return 0;
    }

    public static function getDiscountAmount($product) {
        $regular = floatval($product['regular_price'] ?? 0);
        $sell = floatval($product['sell_price'] ?? 0);
        if ($regular > $sell) {
            return $regular - $sell;
        }
        return 0;
    }

    public static function recalculateDemand() {
        $db = new \Core\Database(require __DIR__ . '/../../config/database.php');
        
        // 1. Get total number of orders placed in the last 30 days
        $sqlTotal = "SELECT COUNT(*) as total_orders FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND status != 'cancelled'";
        $stmtTotal = $db->query($sqlTotal);
        $totalOrders = (int)($stmtTotal->fetch()['total_orders'] ?? 0);

        if ($totalOrders > 0) {
            // 2. Reset demand
            $db->query("UPDATE products SET demand_percentage = 0");

            // 3. Calculate demand per product (percentage of orders containing this product)
            $sqlItems = "SELECT oi.product_id, COUNT(DISTINCT oi.order_id) as order_count 
                         FROM order_items oi
                         JOIN orders o ON oi.order_id = o.id
                         WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) 
                         AND o.status != 'cancelled'
                         GROUP BY oi.product_id";
            $stmtItems = $db->query($sqlItems);
            $items = $stmtItems->fetchAll();

            foreach ($items as $item) {
                $pid = $item['product_id'];
                $count = $item['order_count'];
                // Calculate percentage (max 100)
                $percent = min(100, round(($count / $totalOrders) * 100));
                
                if ($percent > 0) {
                    $db->query("UPDATE products SET demand_percentage = :pct WHERE id = :id", [
                        'pct' => $percent,
                        'id' => $pid
                    ]);
                }
            }
        }
    }

    public static function getImageUrl($imagePath, $base = null) {
        if ($base === null) {
            $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
        }
        $img = trim($imagePath ?? '');
        if (empty($img)) {
            return !empty($base) ? rtrim($base, '/') . '/images/default-product.svg' : '/images/default-product.svg';
        }
        if (strpos($img, 'http://') === 0 || strpos($img, 'https://') === 0) {
            return $img;
        }
        $clean = preg_replace('#^/?(sodai-dorkar/public/|public/)#', '', ltrim($img, '/'));
        return !empty($base) ? rtrim($base, '/') . '/' . $clean : '/' . $clean;
    }


    /**
     * Get user-friendly label for offer limit / frequency
     */
    public static function getOfferLimitLabel($limit, $locale = 'bn') {
        $limit = trim((string)$limit);
        if ($limit === '' || $limit === 'unlimited') {
            return '';
        }
        if ($limit === '1') {
            return ($locale === 'bn') ? 'গ্রাহক প্রতি ১ বার' : 'Limit: 1 time per customer';
        }
        if ($limit === '2') {
            return ($locale === 'bn') ? 'গ্রাহক প্রতি ২ বার' : 'Limit: 2 times per customer';
        }
        if ($limit === '3') {
            return ($locale === 'bn') ? 'গ্রাহক প্রতি ৩ বার' : 'Limit: 3 times per customer';
        }
        if ($limit === '5') {
            return ($locale === 'bn') ? 'গ্রাহক প্রতি ৫ বার' : 'Limit: 5 times per customer';
        }
        if ($limit === 'first_order') {
            return ($locale === 'bn') ? 'শুধুমাত্র ১ম অর্ডারে' : 'First order only';
        }
        if ($limit === 'first_month') {
            return ($locale === 'bn') ? 'প্রথম ১ মাস (৩০ দিন)' : 'First 30 days only';
        }
        if (is_numeric($limit) && (int)$limit > 0) {
            return ($locale === 'bn') ? "গ্রাহক প্রতি {$limit} বার" : "Limit: {$limit} times per customer";
        }
        return $limit;
    }

    /**
     * Check whether a customer is eligible to receive a variant offer based on frequency / limits
     */
    public static function checkVariantOfferEligibility($productId, $variantTitle, $offerLimit, $customerId = null, $phone = null) {
        $limit = trim((string)$offerLimit);
        if ($limit === '' || $limit === 'unlimited') {
            return ['eligible' => true, 'used_count' => 0, 'limit' => 'unlimited'];
        }

        $config = require __DIR__ . '/../../config/database.php';
        $db = new \Core\Database($config);

        // Normalize phone if provided
        $cleanPhone = null;
        if (!empty($phone)) {
            $digits = preg_replace('/[^0-9]/', '', (string)$phone);
            if (strlen($digits) >= 10) {
                $cleanPhone = substr($digits, -10);
            } else {
                $cleanPhone = $digits;
            }
        }

        // Rule: Only on first order ever
        if ($limit === 'first_order') {
            $pastOrders = 0;
            if (!empty($customerId)) {
                $stmt = $db->query("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status != 'cancelled'", [(int)$customerId]);
                $pastOrders = (int)$stmt->fetchColumn();
            } elseif (!empty($cleanPhone)) {
                $stmt = $db->query("SELECT COUNT(*) FROM orders WHERE contact_number LIKE ? AND status != 'cancelled'", ['%' . $cleanPhone . '%']);
                $pastOrders = (int)$stmt->fetchColumn();
            }
            if ($pastOrders > 0) {
                return [
                    'eligible' => false,
                    'reason' => 'first_order_used',
                    'limit_label' => 'শুধুমাত্র প্রথম অর্ডারে প্রযোজ্য'
                ];
            }
            return ['eligible' => true, 'used_count' => 0, 'limit' => 'first_order'];
        }

        // Rule: First month of customer registration / first order
        if ($limit === 'first_month') {
            if (!empty($customerId)) {
                $stmt = $db->query("SELECT created_at, DATEDIFF(NOW(), created_at) as days_old FROM customers WHERE id = ?", [(int)$customerId]);
                $cust = $stmt->fetch();
                if ($cust && isset($cust['days_old']) && (int)$cust['days_old'] > 30) {
                    return [
                        'eligible' => false,
                        'reason' => 'first_month_expired',
                        'limit_label' => 'অ্যাকাউন্টের প্রথম ১ মাস (৩০ দিন) অতিক্রান্ত হয়েছে'
                    ];
                }
            } elseif (!empty($cleanPhone)) {
                $stmt = $db->query("SELECT MIN(created_at) as first_date, DATEDIFF(NOW(), MIN(created_at)) as days_old FROM orders WHERE contact_number LIKE ? AND status != 'cancelled'", ['%' . $cleanPhone . '%']);
                $firstOrder = $stmt->fetch();
                if ($firstOrder && !empty($firstOrder['first_date']) && (int)$firstOrder['days_old'] > 30) {
                    return [
                        'eligible' => false,
                        'reason' => 'first_month_expired',
                        'limit_label' => 'প্রথম ৩০ দিনের অফার সময়সীমা অতিক্রান্ত হয়েছে'
                    ];
                }
            }
            return ['eligible' => true, 'used_count' => 0, 'limit' => 'first_month'];
        }

        // Rule: Maximum N times per customer
        $maxTimes = is_numeric($limit) ? (int)$limit : 1;
        if ($maxTimes <= 0) $maxTimes = 1;

        // If neither customerId nor phone is known (pure guest visiting site), they are eligible to claim it initially
        if (empty($customerId) && empty($cleanPhone)) {
            return ['eligible' => true, 'used_count' => 0, 'max_limit' => $maxTimes];
        }

        // Count how many times this customer has ordered this variant with the offer
        $usedCount = 0;

        // 1. Check variant_offer_usages table
        try {
            $stmt = $db->query(
                "SELECT COUNT(*) FROM variant_offer_usages vou 
                 LEFT JOIN orders o ON vou.order_id = o.id 
                 WHERE vou.product_id = ? 
                   AND vou.variant_title = ?
                   AND (o.status IS NULL OR o.status != 'cancelled')
                   AND (
                       (? IS NOT NULL AND vou.customer_id = ?) 
                       OR (? IS NOT NULL AND vou.phone LIKE ?)
                   )",
                [
                    (int)$productId,
                    $variantTitle,
                    $customerId ? (int)$customerId : null,
                    $customerId ? (int)$customerId : null,
                    $cleanPhone,
                    $cleanPhone ? '%' . $cleanPhone . '%' : null
                ]
            );
            $usedCount = (int)$stmt->fetchColumn();
        } catch (\Throwable $e) {}

        // 2. Also check order_items table for historical orders
        if ($usedCount < $maxTimes) {
            try {
                $stmtItems = $db->query(
                    "SELECT COUNT(*) FROM order_items oi
                     JOIN orders o ON oi.order_id = o.id
                     WHERE oi.product_id = ?
                       AND o.status != 'cancelled'
                       AND (
                           (? IS NOT NULL AND o.customer_id = ?) 
                           OR (? IS NOT NULL AND o.contact_number LIKE ?)
                       )
                       AND oi.unit_title LIKE ?
                       AND oi.unit_title LIKE '%[🎁%'",
                    [
                        (int)$productId,
                        $customerId ? (int)$customerId : null,
                        $customerId ? (int)$customerId : null,
                        $cleanPhone,
                        $cleanPhone ? '%' . $cleanPhone . '%' : null,
                        '%' . $variantTitle . '%'
                    ]
                );
                $histCount = (int)$stmtItems->fetchColumn();
                $usedCount = max($usedCount, $histCount);
            } catch (\Throwable $e) {}
        }

        if ($usedCount >= $maxTimes) {
            return [
                'eligible' => false,
                'reason' => 'limit_reached',
                'used_count' => $usedCount,
                'max_limit' => $maxTimes,
                'limit_label' => "গ্রাহক প্রতি সর্বোচ্চ {$maxTimes} বার প্রযোজ্য (আপনি ইতিমধ্যে গ্রহণ করেছেন)"
            ];
        }

        return [
            'eligible' => true,
            'used_count' => $usedCount,
            'max_limit' => $maxTimes
        ];
    }

    /**
     * Record variant offer usage for a placed order
     */
    public static function recordVariantOfferUsage($orderId, $productId, $variantTitle, $offerText, $customerId = null, $phone = null) {
        if (empty($offerText)) return;
        $db = \Core\Database::getInstance();
        try {
            $stmt = $db->query(
                "INSERT INTO variant_offer_usages (product_id, variant_title, offer_text, customer_id, phone, order_id, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [
                    (int)$productId,
                    $variantTitle,
                    $offerText,
                    $customerId ? (int)$customerId : null,
                    $phone ? trim($phone) : null,
                    $orderId ? (int)$orderId : null
                ]
            );
        } catch (\Throwable $e) {
            error_log("Failed to record variant offer usage: " . $e->getMessage());
        }
    }

    /**
     * Determine criteria data for a product (cutting, dressing, bogo, variant offers)
     */
    public static function getCriteriaData($product, $locale = 'bn') {
        $addons = [];
        if (!empty($product['addons_json'])) {
            $decoded = is_string($product['addons_json']) ? json_decode($product['addons_json'], true) : $product['addons_json'];
            if (is_array($decoded)) {
                $addons = $decoded;
            }
        }

        // 2. Check BOGO
        $specialBadge = $product['special_badge'] ?? 'none';
        $isBogo = ($specialBadge === 'bogo');

        // 3. Category & Name checks for smart heuristics
        $nameLower = mb_strtolower($product['name'] ?? '', 'UTF-8');
        $catName = mb_strtolower($product['category_name'] ?? '', 'UTF-8');
        $catSlug = mb_strtolower($product['category_slug'] ?? $product['slug'] ?? '', 'UTF-8');

        // 4. Check if product is Fish (মাছ)
        $fishRegex = '/(মাছ|ইলিশ|রুই|কাতলা|পাঙ্গাশ|পাঙ্গাস|তেলাপিয়া|তেলাপিয়া|চিংড়ি|চিংড়ি|বোয়াল|বোয়াল|ট্যাংরা|টেংরা|মাগুর|শিং|কৈ|পাবদা|কোরাল|রূপচাঁদা|রূপচাদা|আইড়|আইড়|বাইলা|বেলে|মলা|কাচকি|বাটা|শোল|টাকি|বাইম|ফলি|মেনি|চিতল|পোয়া|পোয়া|লইট্টা|শুঁটকি|শুটকি|fish|seafood|prawn|shrimp|hilsa|salmon)/iu';
        $isFish = ($specialBadge === 'fresh_catch')
            || preg_match($fishRegex, $nameLower)
            || (!empty($catName) && preg_match('/(মাছ|fish|seafood)/iu', $catName))
            || (!empty($catSlug) && preg_match('/(fish|seafood)/iu', $catSlug));

        // 5. Check if product is Poultry / Meat (মুরগি / মাংস)
        $meatRegex = '/(মুরগি|মুরগী|চিকেন|ব্রয়লার|ব্রয়লার|সোনালী|সোনালি|কক|লেয়ার|লেয়ার|হাঁস|গরু|খাসি|ছাগল|বিফ|মাটন|রোস্ট|কলিজা|গিলা|মাথা|chicken|poultry|beef|mutton|meat)/iu';
        $isMeat = ($specialBadge === 'halal_meat')
            || preg_match($meatRegex, $nameLower)
            || (!empty($catName) && preg_match('/(মাংস|মুরগি|chicken|meat|beef|mutton)/iu', $catName))
            || (!empty($catSlug) && preg_match('/(meat|chicken|beef|mutton)/iu', $catSlug));

        // 5.5. Check if product has custom variants with special offers (e.g. '৩০ কিনলে ১টি ফ্রি')
        $hasVariantOffers = false;
        $variantOfferLabel = '';
        $variantOfferLimit = 'unlimited';
        $variantOfferLimitLabel = '';
        if (!empty($product['unit_variants_json'])) {
            $vDecoded = is_string($product['unit_variants_json']) ? json_decode($product['unit_variants_json'], true) : $product['unit_variants_json'];
            if (is_array($vDecoded)) {
                foreach ($vDecoded as $v) {
                    if (!empty($v['offer'])) {
                        $hasVariantOffers = true;
                        if (empty($variantOfferLabel)) {
                            $variantOfferLabel = trim($v['offer']);
                            $variantOfferLimit = trim($v['offer_limit'] ?? 'unlimited');
                            $variantOfferLimitLabel = self::getOfferLimitLabel($variantOfferLimit, $locale);
                        }
                    }
                }
            }
        }

        // 6. Only products with explicit addons, BOGO, or pack size offers configured will have quick modal
        $hasAddons = !empty($addons) && is_array($addons) && count($addons) > 0;
        $hasCriteria = $hasAddons || $isBogo || $hasVariantOffers;

        // Visual labels
        $badgeLabel = '';
        $buttonLabel = ($locale === 'bn' ? 'ব্যাগে যোগ করুন' : 'Add to Bag');
        $criteriaType = 'none';

        if ($isBogo && $hasAddons) {
            $criteriaType = 'both';
            $badgeLabel = ($locale === 'bn' ? '🎁 ১+১ ফ্রি ও কাটিং সুবিধা' : '🎁 BOGO & Cut Option');
            $buttonLabel = ($locale === 'bn' ? '🎁 ১+১ ও কাটিং পছন্দ করুন' : '🎁 BOGO & Choose Cut');
        } elseif ($isBogo) {
            $criteriaType = 'bogo';
            $badgeLabel = ($locale === 'bn' ? '🎁 ১+১ ফ্রি' : '🎁 Buy 1 Get 1 Free');
            $buttonLabel = ($locale === 'bn' ? '🎁 ১+১ অফার সহ নিন' : '🎁 Get BOGO Offer');
        } elseif ($hasAddons) {
            if ($isFish) {
                $criteriaType = 'fish_cutting';
                $badgeLabel = ($locale === 'bn' ? '🔪 মাছ কাটিং সুবিধা' : '🔪 Fish Cut Option');
                $buttonLabel = ($locale === 'bn' ? '🔪 কাটিং পছন্দ করুন' : '🔪 Choose Cut');
            } elseif ($isMeat) {
                $criteriaType = 'dressing';
                $badgeLabel = ($locale === 'bn' ? '🔪 ড্রেসিং সুবিধা' : '🔪 Dressing Option');
                $buttonLabel = ($locale === 'bn' ? '🔪 ড্রেসিং পছন্দ করুন' : '🔪 Choose Dressing');
            } else {
                $criteriaType = 'custom_addons';
                $badgeLabel = ($locale === 'bn' ? '🔪 কাটিং/ড্রেসিং সুবিধা' : '🔪 Options Available');
                $buttonLabel = ($locale === 'bn' ? '🔪 অপশন পছন্দ করুন' : '🔪 Choose Options');
            }
        } elseif ($hasVariantOffers) {
            $criteriaType = 'variant_offer';
            $badgeLabel = (strpos($variantOfferLabel, '🎁') === false ? '🎁 ' : '') . $variantOfferLabel;
            if (!empty($variantOfferLimitLabel)) {
                $badgeLabel .= " ({$variantOfferLimitLabel})";
            }
            $buttonLabel = ($locale === 'bn' ? '🎁 অফার সহ সাইজ বাছুন' : '🎁 Choose Size & Offer');
        }

        return [
            'has_criteria' => $hasCriteria,
            'has_addons' => $hasAddons,
            'has_variant_offers' => $hasVariantOffers,
            'variant_offer_label' => $variantOfferLabel,
            'variant_offer_limit' => $variantOfferLimit,
            'variant_offer_limit_label' => $variantOfferLimitLabel,
            'is_bogo' => $isBogo,
            'is_fish' => $isFish,
            'is_meat' => $isMeat,
            'criteria_type' => $criteriaType,
            'badge_label' => $badgeLabel,
            'button_label' => $buttonLabel,
            'addons' => $addons
        ];
    }
}
