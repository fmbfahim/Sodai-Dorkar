<?php

namespace Controllers;

use Core\View;
use Core\Database;
use Core\Lang;

class ShopController {
    
    private $db;

    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        
        // Initialize language system
        Lang::init();
    }

    /**
     * In-memory descendant traversal (0 SQL queries!)
     */
    public function getCategoryDescendantIds($categoryId, ?array $childrenMap = null) {
        if ($childrenMap === null) {
            $tree = $this->getCachedCategoryTree();
            $childrenMap = $tree['childrenMap'];
        }

        $ids = [(int)$categoryId];
        $queue = [(int)$categoryId];

        while (!empty($queue)) {
            $curr = array_shift($queue);
            if (!empty($childrenMap[$curr])) {
                foreach ($childrenMap[$curr] as $chId) {
                    $chId = (int)$chId;
                    if (!in_array($chId, $ids, true)) {
                        $ids[] = $chId;
                        $queue[] = $chId;
                    }
                }
            }
        }
        return $ids;
    }

    /**
     * Cached Category Tree with recursive in-memory product counts (eliminates 100+ N+1 SQL queries!)
     */
    private function getCachedCategoryTree(): array {
        return \Core\Cache::remember('category_tree_v1', 600, function () {
            $allCategories = $this->db->query("SELECT categories.* FROM categories ORDER BY categories.name ASC")->fetchAll();

            $catById = [];
            $childrenMap = [];
            foreach ($allCategories as $cat) {
                $catById[$cat['id']] = $cat;
                $pId = !empty($cat['parent_id']) ? (int)$cat['parent_id'] : 0;
                if (!isset($childrenMap[$pId])) $childrenMap[$pId] = [];
                $childrenMap[$pId][] = (int)$cat['id'];
            }

            // Direct product counts per category (1 single query)
            $prodCountsByCat = [];
            $rawCounts = $this->db->query("SELECT category_id, COUNT(*) as cnt FROM products WHERE availability_status IN ('in_stock', 'available') GROUP BY category_id")->fetchAll();
            foreach ($rawCounts as $rc) {
                $prodCountsByCat[$rc['category_id']] = (int)$rc['cnt'];
            }

            // Attach recursive product count and subcategory count purely in memory (0 extra queries!)
            foreach ($allCategories as &$cat) {
                $descIds = $this->getCategoryDescendantIds($cat['id'], $childrenMap);
                $totalProds = 0;
                foreach ($descIds as $dId) {
                    $totalProds += $prodCountsByCat[$dId] ?? 0;
                }
                $cat['total_product_count'] = $totalProds;
                $cat['product_count'] = $prodCountsByCat[$cat['id']] ?? 0;
                $cat['sub_count'] = isset($childrenMap[$cat['id']]) ? count($childrenMap[$cat['id']]) : 0;
                $catById[$cat['id']]['total_product_count'] = $totalProds;
                $catById[$cat['id']]['product_count'] = $cat['product_count'];
                $catById[$cat['id']]['sub_count'] = $cat['sub_count'];
            }
            unset($cat);

            // Determine main categories (top-level or children of single root)
            $rootIds = $childrenMap[0] ?? [];
            if (count($rootIds) === 1 && isset($childrenMap[$rootIds[0]])) {
                $mainCatIds = $childrenMap[$rootIds[0]];
            } else {
                $mainCatIds = $rootIds;
            }

            $mainCategories = [];
            foreach ($mainCatIds as $mId) {
                if (isset($catById[$mId])) {
                    $mainCategories[] = $catById[$mId];
                }
            }

            // Sort main categories: feature 'রান্নাবান্না'/'খাদ্য ও মুদি' first, followed by categories with children/products
            usort($mainCategories, function($a, $b) use ($childrenMap) {
                $aIsCooking = (mb_strpos($a['name'], 'রান্না') !== false || mb_strpos($a['name'], 'খাদ্য') !== false);
                $bIsCooking = (mb_strpos($b['name'], 'রান্না') !== false || mb_strpos($b['name'], 'খাদ্য') !== false);
                if ($aIsCooking && !$bIsCooking) return -1;
                if (!$aIsCooking && $bIsCooking) return 1;
                $aHasChildren = !empty($childrenMap[$a['id']]) ? 1 : 0;
                $bHasChildren = !empty($childrenMap[$b['id']]) ? 1 : 0;
                if ($aHasChildren !== $bHasChildren) return $bHasChildren - $aHasChildren;
                return strcmp($a['name'], $b['name']);
            });

            $categoriesWithProducts = array_values(array_filter($allCategories, function ($c) {
                return ($c['product_count'] ?? 0) > 0;
            }));

            return [
                'allCategories' => $allCategories,
                'catById' => $catById,
                'childrenMap' => $childrenMap,
                'mainCategories' => $mainCategories,
                'categoriesWithProducts' => $categoriesWithProducts,
            ];
        }, 'categories');
    }

    public function index() {
        // Get filter parameters
        $categoryId = $_GET['category'] ?? null;
        $subId = $_GET['sub'] ?? null;
        $search = $_GET['search'] ?? '';
        $isDeals = isset($_GET['deals']) && $_GET['deals'] == '1';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 24;
        $isPartialCards = isset($_GET['partial_cards']) && $_GET['partial_cards'] == '1';

        // Load cached category tree (0 SQL queries on cache hit!)
        $catTree = $this->getCachedCategoryTree();
        $allCategories = $catTree['allCategories'];
        $catById = $catTree['catById'];
        $childrenMap = $catTree['childrenMap'];
        $mainCategories = $catTree['mainCategories'];
        $categories = $catTree['categoriesWithProducts'];

        // Smart Category Drill-Down
        if ($subId && isset($catById[$subId]) && !empty($childrenMap[$subId])) {
            $categoryId = $subId;
            $subId = null;
        }

        // Determine if any filter is active
        $isFiltered = !empty($categoryId) || !empty($subId) || (isset($_GET['search']) && trim($_GET['search']) !== '') || $isDeals;

        // Determine active category, parent category and subcategories
        $activeCategory = null;
        $parentCategory = null;
        $subCategories = [];
        $targetCatId = null;
        $bannerTitle = null;

        if ($categoryId && isset($catById[$categoryId])) {
            $selectedCat = $catById[$categoryId];
            if (!empty($childrenMap[$categoryId])) {
                // Category itself has subcategories (e.g. user clicked "রান্নার উপাদান ও মুদি")
                $activeCategory = $selectedCat;
                if (!empty($selectedCat['parent_id']) && isset($catById[$selectedCat['parent_id']])) {
                    $parentCategory = $catById[$selectedCat['parent_id']];
                }
                foreach ($childrenMap[$categoryId] as $sId) {
                    if (isset($catById[$sId])) $subCategories[] = $catById[$sId];
                }
            } elseif (!empty($selectedCat['parent_id']) && isset($catById[$selectedCat['parent_id']])) {
                // Category is a leaf subcategory (e.g. "চাল ও শস্য"), show its siblings under parent
                $parentCategory = !empty($catById[$selectedCat['parent_id']]['parent_id']) && isset($catById[$catById[$selectedCat['parent_id']]['parent_id']]) 
                    ? $catById[$catById[$selectedCat['parent_id']]['parent_id']] 
                    : null;
                $activeCategory = $catById[$selectedCat['parent_id']];
                $subId = $categoryId;
                if (!empty($childrenMap[$activeCategory['id']])) {
                    foreach ($childrenMap[$activeCategory['id']] as $sId) {
                        if (isset($catById[$sId])) $subCategories[] = $catById[$sId];
                    }
                }
            } else {
                $activeCategory = $selectedCat;
            }
            $targetCatId = $subId ?: $categoryId;
            $bannerTitle = $activeCategory['name'] ?? null;
        } elseif ($subId && isset($catById[$subId])) {
            $selectedSub = $catById[$subId];
            if (!empty($selectedSub['parent_id']) && isset($catById[$selectedSub['parent_id']])) {
                $activeCategory = $catById[$selectedSub['parent_id']];
                if (!empty($activeCategory['parent_id']) && isset($catById[$activeCategory['parent_id']])) {
                    $parentCategory = $catById[$activeCategory['parent_id']];
                }
                if (!empty($childrenMap[$activeCategory['id']])) {
                    foreach ($childrenMap[$activeCategory['id']] as $sId) {
                        if (isset($catById[$sId])) $subCategories[] = $catById[$sId];
                    }
                }
            } else {
                $activeCategory = $selectedSub;
            }
            $targetCatId = $subId;
            $bannerTitle = $selectedSub['name'] ?? null;
        } elseif (!empty($search)) {
            $bannerTitle = (Lang::locale() === 'bn') ? 'অনুসন্ধান ফলাফল: "' . htmlspecialchars($search) . '"' : 'Search Results: "' . htmlspecialchars($search) . '"';
        } elseif ($isDeals) {
            $bannerTitle = (Lang::locale() === 'bn') ? 'বিশেষ অফার ও ডিলসমূহ' : 'Special Offers & Deals';
        } else {
            // Home visit (no filters applied) - showcase top popular products storewide!
            $targetCatId = null;
            $activeCategory = null;
            $parentCategory = null;
            $subCategories = [];
            $bannerTitle = (Lang::locale() === 'bn') ? 'সবচেয়ে জনপ্রিয় পণ্যসমূহ' : 'Most Popular Products';
        }

        // Fetch products using single aggregated JOIN + File Cache (0 SQL queries on cache hit!)
        $fetchProducts = function () use ($targetCatId, $childrenMap, $search, $isDeals) {
            $sql = "SELECT products.*, categories.name as category_name,
                           COALESCE(oi_agg.total_sold, 0) AS total_sold
                    FROM products
                    LEFT JOIN categories ON products.category_id = categories.id
                    LEFT JOIN (
                        SELECT product_id, SUM(quantity) AS total_sold
                        FROM order_items
                        GROUP BY product_id
                    ) oi_agg ON oi_agg.product_id = products.id
                    WHERE products.availability_status IN ('in_stock', 'available')";
            $params = [];

            if ($targetCatId) {
                $catIds = $this->getCategoryDescendantIds($targetCatId, $childrenMap);
                if (!empty($catIds)) {
                    $inPlaceholders = [];
                    foreach ($catIds as $idx => $cId) {
                        $pKey = "cat_id_" . $idx;
                        $inPlaceholders[] = ":" . $pKey;
                        $params[$pKey] = $cId;
                    }
                    $sql .= " AND products.category_id IN (" . implode(',', $inPlaceholders) . ")";
                }
            }

            if ($search) {
                $terms = self::expandSearchTerms($search);
                $searchClauses = [];
                foreach ($terms as $idx => $t) {
                    $k = 's_' . $idx;
                    $searchClauses[] = "(products.name LIKE :{$k} OR products.sku LIKE :{$k} OR products.description LIKE :{$k} OR products.tags LIKE :{$k})";
                    $params[$k] = "%{$t}%";
                }
                $sql .= " AND (" . implode(' OR ', $searchClauses) . ")";
            }

            if ($isDeals) {
                $sql .= " AND products.regular_price IS NOT NULL AND products.regular_price > products.sell_price";
            }

            $sql .= " ORDER BY products.demand_percentage DESC, total_sold DESC, (CASE WHEN products.regular_price > products.sell_price THEN 1 ELSE 0 END) DESC, products.created_at DESC";
            $stmt = $this->db->query($sql, $params);
            return $stmt->fetchAll();
        };

        if (trim($search) === '') {
            $cacheKey = 'home_products_cat_' . (int)$targetCatId . '_deals_' . ($isDeals ? '1' : '0');
            $allProducts = \Core\Cache::remember($cacheKey, 300, $fetchProducts, 'catalog');
        } else {
            $allProducts = $fetchProducts();
        }

        $totalProducts = count($allProducts);
        $topPopularProduct = !empty($allProducts) ? $allProducts[0] : null;

        // Derive special deals directly from cached products (0 extra SQL queries!)
        $dealProducts = array_values(array_filter($allProducts, function ($p) {
            return \Models\Product::hasDiscount($p) || !empty($p['special_badge']) || intval($p['demand_percentage'] ?? 0) >= 30;
        }));
        $dealProducts = array_slice(!empty($dealProducts) ? $dealProducts : $allProducts, 0, 10);

        // Paginate DOM output so mobile loads 24 products (~180KB) instead of 174+ (~1.3MB) at once!
        $offset = ($page - 1) * $perPage;
        $products = array_slice($allProducts, $offset, $perPage);
        $hasMoreProducts = ($offset + count($products)) < $totalProducts;
        $remainingProducts = max(0, $totalProducts - ($offset + count($products)));

        // Fast AJAX Load-More response (returns only the next batch of product cards!)
        if ($isPartialCards) {
            return View::render('shop/index', [
                'products' => $products,
                'totalProducts' => $totalProducts,
                'currentPage' => $page,
                'perPage' => $perPage,
                'hasMoreProducts' => $hasMoreProducts,
                'remainingProducts' => $remainingProducts,
                'isPartialCards' => true,
                'isFiltered' => $isFiltered,
                'offset' => $offset,
            ]);
        }

        // Subcategory list subtitle for the hero banner
        if ($isFiltered && !empty($subCategories)) {
            $subNames = array_map(function($s) { return $s['name']; }, $subCategories);
            $bannerSubtitle = implode(', ', array_slice($subNames, 0, 7));
        } elseif (!empty($search)) {
            $bannerSubtitle = (Lang::locale() === 'bn') ? $totalProducts . ' টি পণ্য পাওয়া গেছে' : $totalProducts . ' items found';
        } elseif ($isDeals) {
            $bannerSubtitle = (Lang::locale() === 'bn') ? 'সেরা ছাড়ে আকর্ষণীয় নিত্যপ্রয়োজনীয় পণ্য' : 'Top discounted daily essentials';
        } else {
            $bannerSubtitle = (Lang::locale() === 'bn') ? 'সেরা মানের নিত্যপ্রয়োজনীয় পণ্য ও দ্রুত ডেলিভারি - আপনার দৈনন্দিন প্রয়োজনের সবকিছু এক জায়গায়' : 'Premium quality fresh groceries delivered fast to your doorstep';
        }

        $parentBackUrl = '';
        if ($parentCategory) {
            $parentBackUrl = '?category=' . $parentCategory['id'];
        }

        return View::render('shop/index', [
            'products' => $products,
            'totalProducts' => $totalProducts,
            'currentPage' => $page,
            'perPage' => $perPage,
            'hasMoreProducts' => $hasMoreProducts,
            'remainingProducts' => $remainingProducts,
            'topPopularProduct' => $topPopularProduct,
            'isFiltered' => $isFiltered,
            'bannerTitle' => $bannerTitle,
            'categories' => $categories,
            'allCategories' => $allCategories,
            'catById' => $catById,
            'mainCategories' => $mainCategories,
            'childrenMap' => $childrenMap,
            'parentCategory' => $parentCategory,
            'activeCategory' => $activeCategory,
            'activeSubId' => $subId,
            'bannerSubtitle' => $bannerSubtitle,
            'subCategories' => $subCategories,
            'parentBackUrl' => $parentBackUrl,
            'dealProducts' => $dealProducts,
            'currentCategory' => $categoryId,
            'search' => $search,
            'isDeals' => $isDeals
        ]);
    }

    public function category() {
        $catId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_GET['category']) ? (int)$_GET['category'] : 0);
        $subId = isset($_GET['sub']) && $_GET['sub'] !== '' ? (int)$_GET['sub'] : null;
        $search = trim($_GET['search'] ?? '');
        $sort = $_GET['sort'] ?? 'newest';
        $minPrice = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
        $maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
        $selectedBrand = isset($_GET['brand']) && $_GET['brand'] !== '' ? (int)$_GET['brand'] : null;
        $inStockOnly = isset($_GET['in_stock']) ? ($_GET['in_stock'] == '1') : true;
        $isDeals = isset($_GET['deals']) && $_GET['deals'] == '1';

        // Load cached category tree (0 SQL queries on cache hit!)
        $catTree = $this->getCachedCategoryTree();
        $allCategories = $catTree['allCategories'];
        $catById = $catTree['catById'];
        $childrenMap = $catTree['childrenMap'];
        $mainCategories = $catTree['mainCategories'];

        // If no catId given, render the complete All Categories directory page!
        if (!$catId || !isset($catById[$catId])) {
            return View::render('shop/all_categories', [
                'allCategories' => $allCategories,
                'mainCategories' => $mainCategories,
                'catById' => $catById,
                'childrenMap' => $childrenMap,
                'search' => $search
            ]);
        }

        $currentCategory = $catById[$catId];

        // Determine Parent Category and Subcategories list
        $parentCategory = null;
        $subCategories = [];

        if (!empty($childrenMap[$catId])) {
            // Category has children (e.g. user selected 'রান্নাবান্না')
            $parentCategory = $currentCategory;
            foreach ($childrenMap[$catId] as $childId) {
                if (isset($catById[$childId])) {
                    $subCategories[] = $catById[$childId];
                }
            }
        } elseif (!empty($currentCategory['parent_id']) && isset($catById[$currentCategory['parent_id']]) && $currentCategory['parent_id'] != 1) {
            // Subcategory whose parent is not root 1 (e.g. user selected 'চাল')
            $parentCategory = $catById[$currentCategory['parent_id']];
            if ($subId === null) {
                $subId = $catId; // Default subcategory to currentCategory
            }
            if (!empty($childrenMap[$parentCategory['id']])) {
                foreach ($childrenMap[$parentCategory['id']] as $childId) {
                    if (isset($catById[$childId])) {
                        $subCategories[] = $catById[$childId];
                    }
                }
            }
        } else {
            $parentCategory = $currentCategory;
        }

        $activeSubId = $subId;
        $activeSubCategory = ($activeSubId && isset($catById[$activeSubId])) ? $catById[$activeSubId] : null;

        // Determine category scope for products
        $targetScopeCatId = $activeSubId ?: ($parentCategory ? $parentCategory['id'] : $currentCategory['id']);
        $filterCatIds = $this->getCategoryDescendantIds($targetScopeCatId);
        
        $parentAllCatIds = $this->getCategoryDescendantIds($parentCategory ? $parentCategory['id'] : $currentCategory['id']);

        // Fetch brands available in this category hierarchy
        $brands = [];
        if (!empty($parentAllCatIds)) {
            $inPlaces = implode(',', array_fill(0, count($parentAllCatIds), '?'));
            $bStmt = $this->db->query("SELECT b.id, b.name, COUNT(p.id) as prod_count 
                FROM brands b 
                JOIN products p ON p.brand_id = b.id 
                WHERE p.category_id IN ($inPlaces) AND p.availability_status IN ('in_stock', 'available')
                GROUP BY b.id, b.name 
                ORDER BY b.name ASC", $parentAllCatIds);
            $brands = $bStmt->fetchAll();
        }

        // Fetch min & max price in this category
        $minPriceBound = 0;
        $maxPriceBound = 1000;
        if (!empty($parentAllCatIds)) {
            $inPlaces = implode(',', array_fill(0, count($parentAllCatIds), '?'));
            $pStmt = $this->db->query("SELECT MIN(sell_price) as min_p, MAX(sell_price) as max_p FROM products WHERE category_id IN ($inPlaces) AND availability_status IN ('in_stock', 'available')", $parentAllCatIds);
            $priceRow = $pStmt->fetch();
            if ($priceRow && $priceRow['max_p'] !== null) {
                $minPriceBound = (float)$priceRow['min_p'];
                $maxPriceBound = (float)$priceRow['max_p'];
            }
        }

        // Build product query with filters
        $sql = "SELECT products.*, categories.name as category_name, brands.name as brand_name 
                FROM products 
                LEFT JOIN categories ON products.category_id = categories.id
                LEFT JOIN brands ON products.brand_id = brands.id 
                WHERE products.availability_status IN ('in_stock', 'available')";
        $params = [];

        if (!empty($filterCatIds)) {
            $inPlaceholders = [];
            foreach ($filterCatIds as $idx => $fId) {
                $pKey = "cat_" . $idx;
                $inPlaceholders[] = ":" . $pKey;
                $params[$pKey] = $fId;
            }
            $sql .= " AND products.category_id IN (" . implode(',', $inPlaceholders) . ")";
        }

        if ($selectedBrand) {
            $sql .= " AND products.brand_id = :brand_id";
            $params['brand_id'] = $selectedBrand;
        }

        if ($minPrice !== null) {
            $sql .= " AND products.sell_price >= :min_price";
            $params['min_price'] = $minPrice;
        }

        if ($maxPrice !== null) {
            $sql .= " AND products.sell_price <= :max_price";
            $params['max_price'] = $maxPrice;
        }

        if ($isDeals) {
            $sql .= " AND products.regular_price IS NOT NULL AND products.regular_price > products.sell_price";
        }

        if ($search) {
            $terms = self::expandSearchTerms($search);
            $searchClauses = [];
            foreach ($terms as $idx => $t) {
                $k = 's_' . $idx;
                $searchClauses[] = "(products.name LIKE :{$k} OR products.sku LIKE :{$k} OR products.description LIKE :{$k} OR products.tags LIKE :{$k})";
                $params[$k] = "%{$t}%";
            }
            $sql .= " AND (" . implode(' OR ', $searchClauses) . ")";
        }

        switch ($sort) {
            case 'price_asc':
                $sql .= " ORDER BY products.sell_price ASC";
                break;
            case 'price_desc':
                $sql .= " ORDER BY products.sell_price DESC";
                break;
            case 'discount':
                $sql .= " ORDER BY (products.regular_price - products.sell_price) DESC";
                break;
            case 'name_asc':
                $sql .= " ORDER BY products.name ASC";
                break;
            case 'newest':
            default:
                $sql .= " ORDER BY products.created_at DESC";
                break;
        }

        $stmt = $this->db->query($sql, $params);
        $products = $stmt->fetchAll();

        return View::render('shop/category', [
            'products' => $products,
            'currentCategory' => $currentCategory,
            'parentCategory' => $parentCategory,
            'subCategories' => $subCategories,
            'activeSubId' => $activeSubId,
            'activeSubCategory' => $activeSubCategory,
            'allCategories' => $allCategories,
            'mainCategories' => $mainCategories,
            'childrenMap' => $childrenMap,
            'brands' => $brands,
            'selectedBrand' => $selectedBrand,
            'minPriceBound' => $minPriceBound,
            'maxPriceBound' => $maxPriceBound,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'sort' => $sort,
            'inStockOnly' => $inStockOnly,
            'isDeals' => $isDeals,
            'search' => $search
        ]);
    }

    public function shop() {
        $catId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_GET['category']) ? (int)$_GET['category'] : 0);
        $subId = isset($_GET['sub']) && $_GET['sub'] !== '' ? (int)$_GET['sub'] : null;
        $search = trim($_GET['search'] ?? '');
        $sort = $_GET['sort'] ?? 'newest';
        $minPrice = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
        $maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
        $selectedBrand = isset($_GET['brand']) && $_GET['brand'] !== '' ? (int)$_GET['brand'] : null;
        $inStockOnly = isset($_GET['in_stock']) ? ($_GET['in_stock'] == '1') : false;
        $isDeals = isset($_GET['deals']) && $_GET['deals'] == '1';

        // Load cached category tree (0 SQL queries on cache hit!)
        $catTree = $this->getCachedCategoryTree();
        $allCategories = $catTree['allCategories'];
        $catById = $catTree['catById'];
        $childrenMap = $catTree['childrenMap'];
        $mainCategories = $catTree['mainCategories'];

        $currentCategory = ($catId && isset($catById[$catId])) ? $catById[$catId] : null;
        $filterCatIds = [];
        if ($currentCategory) {
            $targetId = ($subId && isset($catById[$subId])) ? $subId : $currentCategory['id'];
            $filterCatIds = $this->getCategoryDescendantIds($targetId, $childrenMap);
        }

        // Cached brands & price bounds (0 SQL queries on cache hit!)
        $shopMeta = \Core\Cache::remember('shop_filters_meta_v1', 300, function () {
            $brands = $this->db->query("SELECT b.id, b.name, COUNT(p.id) as prod_count 
                FROM brands b 
                JOIN products p ON p.brand_id = b.id 
                WHERE p.availability_status IN ('in_stock', 'available')
                GROUP BY b.id, b.name 
                ORDER BY b.name ASC")->fetchAll();
            $priceRow = $this->db->query("SELECT MIN(sell_price) as min_p, MAX(sell_price) as max_p FROM products WHERE availability_status IN ('in_stock', 'available')")->fetch();
            return [
                'brands' => $brands,
                'min_p'  => ($priceRow && $priceRow['min_p'] !== null) ? (float)$priceRow['min_p'] : 0,
                'max_p'  => ($priceRow && $priceRow['max_p'] !== null) ? (float)$priceRow['max_p'] : 1000,
            ];
        }, 'catalog');

        $brands = $shopMeta['brands'];
        $minPriceBound = $shopMeta['min_p'];
        $maxPriceBound = $shopMeta['max_p'];

        // Query products
        $sql = "SELECT products.*, categories.name as category_name, brands.name as brand_name 
                FROM products 
                LEFT JOIN categories ON products.category_id = categories.id
                LEFT JOIN brands ON products.brand_id = brands.id 
                WHERE products.availability_status IN ('in_stock', 'available')";
        $params = [];

        if ($selectedBrand) {
            $sql .= " AND products.brand_id = :brand_id";
            $params['brand_id'] = $selectedBrand;
        }

        if ($minPrice !== null) {
            $sql .= " AND products.sell_price >= :min_price";
            $params['min_price'] = $minPrice;
        }

        if ($maxPrice !== null) {
            $sql .= " AND products.sell_price <= :max_price";
            $params['max_price'] = $maxPrice;
        }

        if ($isDeals) {
            $sql .= " AND products.regular_price IS NOT NULL AND products.regular_price > products.sell_price";
        }

        if ($search) {
            $terms = self::expandSearchTerms($search);
            $searchClauses = [];
            foreach ($terms as $idx => $t) {
                $k = 's_' . $idx;
                $searchClauses[] = "(products.name LIKE :{$k} OR products.sku LIKE :{$k} OR products.description LIKE :{$k} OR products.tags LIKE :{$k})";
                $params[$k] = "%{$t}%";
            }
            $sql .= " AND (" . implode(' OR ', $searchClauses) . ")";
        }

        // Sorting
        switch ($sort) {
            case 'price_asc':
                $sql .= " ORDER BY products.sell_price ASC";
                break;
            case 'price_desc':
                $sql .= " ORDER BY products.sell_price DESC";
                break;
            case 'deals':
                $sql .= " ORDER BY (products.regular_price - products.sell_price) DESC, products.id DESC";
                break;
            case 'name_asc':
                $sql .= " ORDER BY products.name ASC";
                break;
            case 'newest':
            default:
                $sql .= " ORDER BY products.created_at DESC, products.id DESC";
                break;
        }

        $stmt = $this->db->query($sql, $params);
        $products = $stmt->fetchAll();

        return View::render('shop/shop', [
            'products' => $products,
            'allCategories' => $allCategories,
            'mainCategories' => $mainCategories,
            'catById' => $catById,
            'childrenMap' => $childrenMap,
            'currentCategory' => $currentCategory,
            'brands' => $brands,
            'minPriceBound' => $minPriceBound,
            'maxPriceBound' => $maxPriceBound,
            'catId' => $catId,
            'search' => $search,
            'sort' => $sort,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'selectedBrand' => $selectedBrand,
            'inStockOnly' => $inStockOnly,
            'isDeals' => $isDeals,
        ]);
    }

    public function product() {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $sku = trim($_GET['sku'] ?? '');

        $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';

        if (!$id && !$sku) {
            header("Location: {$base}/");
            exit;
        }

        if ($id) {
            $stmt = $this->db->query("
                SELECT p.*, c.name as category_name, c.parent_id as category_parent_id, b.name as brand_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                LEFT JOIN brands b ON p.brand_id = b.id 
                WHERE p.id = ?
            ", [$id]);
        } else {
            $stmt = $this->db->query("
                SELECT p.*, c.name as category_name, c.parent_id as category_parent_id, b.name as brand_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                LEFT JOIN brands b ON p.brand_id = b.id 
                WHERE p.sku = ?
            ", [$sku]);
        }
        $product = $stmt->fetch();

        $isAdmin = (isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'super_admin'])) || (isset($_GET['preview']) && $_GET['preview'] == '1');

        if (!$product || (!$isAdmin && !in_array($product['availability_status'] ?? '', ['in_stock', 'available']))) {
            http_response_code(404);
            return View::render('errors/404', [
                'title' => '৪০৪ - পণ্যটি খুঁজে পাওয়া যায়নি',
                'base' => $base
            ]);
        }

        // Fetch parent category if exists
        $parentCategory = null;
        if (!empty($product['category_parent_id'])) {
            $pCatStmt = $this->db->query("SELECT * FROM categories WHERE id = ?", [$product['category_parent_id']]);
            $parentCategory = $pCatStmt->fetch();
        }

        // Fetch related products (same category or popular items)
        $relatedProducts = [];
        if (!empty($product['category_id'])) {
            $relStmt = $this->db->query("
                SELECT p.*, c.name as category_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                WHERE p.category_id = ? AND p.id != ? AND p.availability_status IN ('in_stock', 'available') 
                ORDER BY p.id DESC LIMIT 8
            ", [$product['category_id'], $product['id']]);
            $relatedProducts = $relStmt->fetchAll();
        }

        if (count($relatedProducts) < 4) {
            $moreStmt = $this->db->query("
                SELECT p.*, c.name as category_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                WHERE p.id != ? AND p.availability_status IN ('in_stock', 'available') 
                ORDER BY p.id DESC LIMIT 6
            ", [$product['id']]);
            $moreProds = $moreStmt->fetchAll();
            $existingIds = array_column($relatedProducts, 'id');
            foreach ($moreProds as $mp) {
                if (!in_array($mp['id'], $existingIds) && count($relatedProducts) < 8) {
                    $relatedProducts[] = $mp;
                }
            }
        }

        // Parse custom variants or heuristics
        $variants = [];
        if (!empty($product['unit_variants_json'])) {
            $decoded = json_decode($product['unit_variants_json'], true);
            if (is_array($decoded)) {
                $variants = $decoded;
            }
        }

        // Locale
        $locale = Lang::locale();

        try {
            \Core\Tracker::trackAction('view_product', "পণ্য দেখেছেন: {$product['name']} (৳" . number_format($product['sell_price']) . ")", [
                'product_id' => $product['id'],
                'product_name' => $product['name'],
                'price' => $product['sell_price']
            ]);
        } catch (\Exception $ex) {}

        return View::render('shop/product_detail', [
            'product' => $product,
            'relatedProducts' => $relatedProducts,
            'parentCategory' => $parentCategory,
            'variants' => $variants,
            'locale' => $locale,
            'isAdmin' => $isAdmin
        ]);
    }

    public function cart() {
        $cart = $_SESSION['cart'] ?? [];
        $subtotal = 0;
        foreach ($cart as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }
        $locale = Lang::locale();
        $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, $locale);
        $deliveryCalc = \Models\Setting::calculateDeliveryCharge($subtotal);

        return View::render('shop/cart', [
            'cart' => $cart,
            'subtotal' => $subtotal,
            'spendMoreOffers' => $spendMoreOffers,
            'deliveryCalc' => $deliveryCalc
        ]);
    }

    public function addToCart() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productId = $_POST['product_id'] ?? null;
            $quantity = (int)($_POST['quantity'] ?? 1);
            $variantTitle = trim($_POST['variant_title'] ?? '');
            $variantPrice = isset($_POST['variant_price']) && $_POST['variant_price'] !== '' ? floatval($_POST['variant_price']) : null;
            $variantQty = isset($_POST['variant_qty']) && $_POST['variant_qty'] !== '' ? floatval($_POST['variant_qty']) : 1.000;
            $variantOffer = trim($_POST['variant_offer'] ?? '');
            $variantOfferLimit = trim($_POST['variant_offer_limit'] ?? '');
            $addonTitle = trim($_POST['addon_title'] ?? '');
            $addonPrice = floatval($_POST['addon_price'] ?? 0);

            if ($productId) {
                // Fetch product to verify and get current price
                $stmt = $this->db->query("SELECT * FROM products WHERE id = ?", [$productId]);
                $product = $stmt->fetch();

                if ($product && in_array($product['availability_status'] ?? '', ['in_stock', 'available'])) {
                    if (!isset($_SESSION['cart'])) {
                        $_SESSION['cart'] = [];
                    }

                    $criteria = \Models\Product::getCriteriaData($product, Lang::locale());
                    $isBogo = !empty($criteria['is_bogo']) || (($product['special_badge'] ?? '') === 'bogo');
                    $bogoTag = (Lang::locale() === 'bn') ? '🎁 ১+১ ফ্রি' : '🎁 BOGO Free';

                    // Auto-detect variant offer and offer_limit from product if not passed
                    if ($variantTitle && !empty($product['unit_variants_json'])) {
                        $decodedVariants = json_decode($product['unit_variants_json'], true);
                        if (is_array($decodedVariants)) {
                            foreach ($decodedVariants as $dv) {
                                if (($dv['title'] ?? '') === $variantTitle) {
                                    if (empty($variantOffer) && !empty($dv['offer'])) {
                                        $variantOffer = trim($dv['offer']);
                                    }
                                    if (empty($variantOfferLimit) && !empty($dv['offer_limit'])) {
                                        $variantOfferLimit = trim($dv['offer_limit']);
                                    }
                                    break;
                                }
                            }
                        }
                    }
                    if (empty($variantOfferLimit)) {
                        $variantOfferLimit = 'unlimited';
                    }

                    // Check customer eligibility for the variant offer limit (e.g. 1 time, 3 times, first month, etc.)
                    $offerNotice = null;
                    if (!empty($variantOffer) && $variantOfferLimit !== 'unlimited') {
                        $cId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null;
                        $cPhone = $_SESSION['customer_phone'] ?? '';
                        if (!$cPhone && $cId) {
                            try {
                                $cRow = $this->db->query("SELECT phone FROM customers WHERE id = ?", [$cId])->fetch();
                                if (!empty($cRow['phone'])) {
                                    $cPhone = $cRow['phone'];
                                }
                            } catch (\Throwable $e) {}
                        }

                        $eligibility = \Models\Product::checkVariantOfferEligibility(
                            $productId,
                            $variantTitle,
                            $variantOfferLimit,
                            $cId,
                            $cPhone
                        );

                        if (empty($eligibility['eligible'])) {
                            $limitReason = $eligibility['limit_label'] ?? 'সীমা অতিক্রান্ত';
                            $offerNotice = (Lang::locale() === 'bn')
                                ? "⚠️ অফারের সীমা: এই বিশেষ অফারটি {$limitReason}। পণ্যটি নিয়মিত মূল্যে কার্টে যোগ করা হয়েছে।"
                                : "⚠️ Offer limit: This offer is {$limitReason}. Added as regular item.";
                            $variantOffer = ''; // Remove free offer bonus tag for this ineligible customer
                        }
                    }

                    if (empty($addonTitle) && !empty($criteria['addons'])) {
                        foreach ($criteria['addons'] as $a) {
                            if (!empty($a['is_default'])) {
                                $addonTitle = $a['name'];
                                $addonPrice = floatval($a['price'] ?? 0);
                                break;
                            }
                        }
                        if (empty($addonTitle) && isset($criteria['addons'][0])) {
                            $addonTitle = $criteria['addons'][0]['name'];
                            $addonPrice = floatval($criteria['addons'][0]['price'] ?? 0);
                        }
                    }

                    $variantPart = $variantTitle;
                    if ($variantTitle && $variantOffer) {
                        $variantPart = "{$variantTitle} [🎁 {$variantOffer}]";
                    }

                    $unitDesc = '';
                    if ($variantPart && $addonTitle) {
                        $unitDesc = "{$variantPart} • {$addonTitle}";
                    } elseif ($variantPart) {
                        $unitDesc = $variantPart;
                    } elseif ($addonTitle) {
                        $unitDesc = $addonTitle;
                    }

                    if ($isBogo) {
                        if ($unitDesc) {
                            if (strpos($unitDesc, '১+১') === false && stripos($unitDesc, 'bogo') === false) {
                                $unitDesc = "{$unitDesc} • {$bogoTag}";
                            }
                        } else {
                            $unitDesc = $bogoTag;
                        }
                    }

                    $cartKey = (string)$productId;
                    if ($unitDesc) {
                        $cartKey .= '_' . md5($unitDesc);
                    }

                    $basePrice = ($variantPrice !== null && $variantPrice > 0) ? $variantPrice : floatval($product['sell_price']);
                    $price = $basePrice + $addonPrice;
                    $displayName = $unitDesc ? $product['name'] . " ({$unitDesc})" : $product['name'];
                    $regPrice = null;
                    if (!empty($product['regular_price'])) {
                        $regBase = $variantTitle ? floatval($product['regular_price']) * ($variantQty > 0 ? $variantQty : 1) : floatval($product['regular_price']);
                        $regPrice = $regBase + $addonPrice;
                    }

                    if (isset($_SESSION['cart'][$cartKey])) {
                        $_SESSION['cart'][$cartKey]['quantity'] += $quantity;
                    } else {
                        $_SESSION['cart'][$cartKey] = [
                            'cart_key' => $cartKey,
                            'product_id' => $product['id'],
                            'name' => $displayName,
                            'price' => $price,
                            'regular_price' => $regPrice,
                            'image' => !empty($product['image_path']) ? $product['image_path'] : '/sodai-dorkar/public/images/default-product.svg',
                            'quantity' => $quantity,
                            'base_qty' => $variantQty > 0 ? $variantQty : 1.000,
                            'variant_title' => $unitDesc,
                            'variant_offer' => $variantOffer,
                            'variant_offer_limit' => $variantOfferLimit,
                            'addon_title' => $addonTitle,
                            'addon_price' => $addonPrice,
                            'stock' => $product['stock_qty'],
                            'special_badge' => $product['special_badge'] ?? 'none',
                            'is_bogo' => $isBogo ? 1 : 0
                        ];
                    }
                    
                    // Synchronize to Incomplete Orders & Track Action
                    try {
                        $incOrderModel = new \Models\IncompleteOrder();
                        $incOrderModel->syncCart($_SESSION['cart']);
                        \Core\Tracker::trackAction('add_to_cart', "কার্টে যোগ করেছেন: {$displayName} (পরিমাণ: {$quantity})", [
                            'product_id' => $product['id'],
                            'name' => $displayName,
                            'price' => $price,
                            'quantity' => $quantity
                        ]);
                    } catch (\Exception $ex) {}

                    // AJAX response
                    if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        $cartCount = 0;
                        $cartTotal = 0;
                        foreach ($_SESSION['cart'] as $item) {
                            $cartCount += $item['quantity'];
                            $cartTotal += $item['price'] * $item['quantity'];
                        }
                        $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($cartTotal, Lang::locale());

                        $toastMsg = Lang::get('toast_added_to_cart');
                        if (!empty($offerNotice)) {
                            $toastMsg = $offerNotice;
                        } elseif ($isBogo) {
                            $toastMsg = (Lang::locale() === 'bn') ? '🎁 ১+১ ফ্রি অফার সহ কার্টে যোগ করা হয়েছে!' : '🎁 Added with Buy 1 Get 1 Free offer!';
                        } elseif (!empty($variantOffer)) {
                            $toastMsg = (Lang::locale() === 'bn') ? "🎁 {$variantOffer} অফার সহ কার্টে যোগ হয়েছে!" : "🎁 Added with offer: {$variantOffer}!";
                        } elseif (!empty($addonTitle)) {
                            $toastMsg = (Lang::locale() === 'bn') ? "🔪 {$addonTitle} সহ কার্টে যোগ হয়েছে!" : "🔪 Added with {$addonTitle}!";
                        }

                        echo json_encode([
                            'status' => 'success',
                            'action' => 'add',
                            'cart_count' => $cartCount,
                            'cart_total' => $cartTotal,
                            'cart' => $_SESSION['cart'],
                            'product_name' => $displayName,
                            'product_id' => $product['id'],
                            'item_price' => $price,
                            'item_qty' => $quantity,
                            'spend_more_offers' => $spendMoreOffers,
                            'offer_notice' => $offerNotice,
                            'message' => $toastMsg
                        ]);
                        exit;
                    }

                    header('Location: /sodai-dorkar/public/cart');
                    exit;
                } else {
                    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode([
                            'status' => 'error',
                            'message' => (Lang::locale() === 'bn') ? 'পণ্যটির স্টক বর্তমানে শেষ।' : 'Product is currently out of stock.'
                        ]);
                        exit;
                    }
                }
            }
        }
        header('Location: /sodai-dorkar/public/');
        exit;
    }

    public function removeFromCart() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $key = $_POST['product_id'] ?? ($_POST['cart_key'] ?? null);
            if ($key && isset($_SESSION['cart'][$key])) {
                $remItemName = $_SESSION['cart'][$key]['name'] ?? 'Item';
                unset($_SESSION['cart'][$key]);
                try {
                    $incOrderModel = new \Models\IncompleteOrder();
                    $incOrderModel->syncCart($_SESSION['cart'] ?? []);
                    \Core\Tracker::trackAction('remove_from_cart', "কার্ট থেকে সরিয়েছেন: {$remItemName}");
                } catch (\Exception $ex) {}
            }

            // AJAX response
            if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                $cartCount = 0;
                $subtotal = 0;
                foreach (($_SESSION['cart'] ?? []) as $item) {
                    $cartCount += $item['quantity'];
                    $subtotal += $item['price'] * $item['quantity'];
                }
                $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, Lang::locale());
                echo json_encode([
                    'status' => 'success',
                    'cart_count' => $cartCount,
                    'cart_total' => $subtotal,
                    'subtotal' => $subtotal,
                    'cart' => $_SESSION['cart'] ?? [],
                    'spend_more_offers' => $spendMoreOffers
                ]);
                exit;
            }
        }
        header('Location: /sodai-dorkar/public/cart');
        exit;
    }
    
    public function updateCart() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $key = $_POST['product_id'] ?? ($_POST['cart_key'] ?? null);
            $quantity = (int)($_POST['quantity'] ?? 1);
            if ($key && isset($_SESSION['cart'][$key])) {
                $updItemName = $_SESSION['cart'][$key]['name'] ?? 'Item';
                if ($quantity > 0) {
                    $_SESSION['cart'][$key]['quantity'] = $quantity;
                    try {
                        $incOrderModel = new \Models\IncompleteOrder();
                        $incOrderModel->syncCart($_SESSION['cart'] ?? []);
                        \Core\Tracker::trackAction('update_cart', "কার্ট আপডেট: {$updItemName} (পরিমাণ: {$quantity})");
                    } catch (\Exception $ex) {}
                } else {
                    unset($_SESSION['cart'][$key]);
                    try {
                        $incOrderModel = new \Models\IncompleteOrder();
                        $incOrderModel->syncCart($_SESSION['cart'] ?? []);
                        \Core\Tracker::trackAction('remove_from_cart', "কার্ট থেকে সরিয়েছেন: {$updItemName}");
                    } catch (\Exception $ex) {}
                }
            }

            // AJAX response
            if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                $cartCount = 0;
                $subtotal = 0;
                foreach (($_SESSION['cart'] ?? []) as $item) {
                    $cartCount += $item['quantity'];
                    $subtotal += $item['price'] * $item['quantity'];
                }
                $itemTotal = 0;
                if (isset($_SESSION['cart'][$key])) {
                    $itemTotal = $_SESSION['cart'][$key]['price'] * $_SESSION['cart'][$key]['quantity'];
                }
                $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, Lang::locale());
                echo json_encode([
                    'status' => 'success',
                    'cart_count' => $cartCount,
                    'cart_total' => $subtotal,
                    'subtotal' => $subtotal,
                    'item_total' => $itemTotal,
                    'quantity' => $quantity,
                    'cart' => $_SESSION['cart'] ?? [],
                    'spend_more_offers' => $spendMoreOffers
                ]);
                exit;
            }
        }
        header('Location: /sodai-dorkar/public/cart');
        exit;
    }

    public function checkout() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        $cart = $_SESSION['cart'] ?? [];
        if (empty($cart)) {
            header('Location: /sodai-dorkar/public/');
            exit;
        }

        // Must be logged in
        if (empty($_SESSION['customer_id'])) {
            header('Location: /sodai-dorkar/public/checkout/auth');
            exit;
        }

        // Stock validation — remove items that are no longer available
        foreach ($cart as $key => $item) {
            $pid = $item['product_id'] ?? $key;
            $stmt = $this->db->query("SELECT availability_status, sell_price FROM products WHERE id = ?", [$pid]);
            $product = $stmt->fetch();
            if (!$product || !in_array($product['availability_status'] ?? '', ['in_stock', 'available'])) {
                unset($_SESSION['cart'][$key]);
            }
        }

        $cart = $_SESSION['cart'] ?? [];
        if (empty($cart)) {
            header('Location: /sodai-dorkar/public/');
            exit;
        }
        
        // Fetch customer details
        $stmt = $this->db->query("
            SELECT c.*, a.name as area_name, z.name as zone_name, p.name as point_name 
            FROM customers c
            LEFT JOIN areas a ON c.area_id = a.id
            LEFT JOIN zones z ON c.zone_id = z.id
            LEFT JOIN points p ON c.point_id = p.id
            WHERE c.id = ?
        ", [$_SESSION['customer_id']]);
        $customer = $stmt->fetch();

        // Synchronize customer info to incomplete order & track checkout page visit
        try {
            $incOrderModel = new \Models\IncompleteOrder();
            $incOrderModel->syncCart($cart, [
                'customer_id' => $customer['id'] ?? null,
                'customer_name' => $customer['name'] ?? null,
                'customer_phone' => $customer['phone'] ?? null,
                'customer_address' => $customer['address_details'] ?? null
            ]);
            \Core\Tracker::trackAction('checkout_view', "চেকআউট পেজে অর্ডার প্রস্তুত করছেন", [
                'customer_name' => $customer['name'] ?? 'Customer'
            ]);
        } catch (\Exception $ex) {}

        // Calculate subtotal & estimated weight
        $subtotal = 0;
        $totalWeightKg = 0;
        foreach ($cart as $item) {
            $subtotal += floatval($item['price']) * floatval($item['quantity'] ?? 1);
            $totalWeightKg += floatval($item['base_qty'] ?? 1.0) * floatval($item['quantity'] ?? 1);
        }

        // Calculate delivery charge
        $deliveryCalc = \Models\Setting::calculateDeliveryCharge(
            $subtotal,
            $customer['area_id'] ?? null,
            $customer['point_id'] ?? null,
            [
                'is_cod' => true,
                'weight_kg' => $totalWeightKg
            ]
        );

        $ecommerceSettings = \Models\Setting::getMultiple([
            'min_order_amount',
            'max_order_amount',
            'express_delivery_enabled',
            'express_delivery_charge',
            'express_delivery_cutoff',
            'express_delivery_time',
            'delivery_slots_enabled',
            'delivery_available_slots',
            'delivery_slot_peak_surcharge',
            'time_slots_enabled',
            'time_slot_morning_fee',
            'time_slot_afternoon_fee',
            'time_slot_evening_fee',
            'delivery_bad_weather_surcharge_enabled',
            'delivery_bad_weather_fee',
            'delivery_bad_weather_notice'
        ]);

        $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, Lang::locale());

        return View::render('shop/checkout', [
            'cart' => $cart,
            'customer' => $customer,
            'deliveryCalc' => $deliveryCalc,
            'ecommerceSettings' => $ecommerceSettings,
            'subtotal' => $subtotal,
            'spendMoreOffers' => $spendMoreOffers
        ]);
    }

    public function placeOrder() {
        if (session_status() === PHP_SESSION_NONE) session_start();

        if (empty($_SESSION['customer_id'])) {
            header('Location: /sodai-dorkar/public/checkout/auth');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $cart = $_SESSION['cart'] ?? [];
            if (empty($cart)) {
                header('Location: /sodai-dorkar/public/');
                exit;
            }

            try {
                $pdo = $this->db->getConnection();
                $pdo->beginTransaction();

                // 1. Get customer details for the order
                $customerId = $_SESSION['customer_id'];
                $stmt = $this->db->query("SELECT area_id, zone_id, point_id, address_details, phone FROM customers WHERE id = ?", [$customerId]);
                $customer = $stmt->fetch();
                
                if (!$customer) {
                    throw new \Exception("Customer not found");
                }

                $areaId = $customer['area_id'] ?? null;
                $zoneId = $customer['zone_id'] ?? null;
                $pointId = $customer['point_id'] ?? null;
                $address = $customer['address_details'];
                $phone = $customer['phone'];

                // 2. Validate Order Subtotal & Weight
                $subtotal = 0;
                $totalWeightKg = 0;
                foreach ($cart as $item) {
                    $subtotal += floatval($item['price']) * floatval($item['quantity'] ?? 1);
                    $totalWeightKg += floatval($item['base_qty'] ?? 1.0) * floatval($item['quantity'] ?? 1);
                }

                $ecommerceSettings = \Models\Setting::getMultiple([
                    'min_order_amount',
                    'max_order_amount'
                ]);

                $minOrder = floatval($ecommerceSettings['min_order_amount'] ?? 0);
                $maxOrder = floatval($ecommerceSettings['max_order_amount'] ?? 0);

                if ($minOrder > 0 && $subtotal < $minOrder) {
                    throw new \Exception("Minimum order amount is ৳" . number_format($minOrder, 2));
                }
                if ($maxOrder > 0 && $subtotal > $maxOrder) {
                    throw new \Exception("Maximum order amount is ৳" . number_format($maxOrder, 2));
                }

                // Payment method & options
                $rawPayment = $_POST['payment_method'] ?? 'cash';
                $paymentMethod = ($rawPayment === 'cod') ? 'cash' : $rawPayment;
                $isExpress = !empty($_POST['is_express']);
                
                // Delivery Calculation
                $deliveryCalc = \Models\Setting::calculateDeliveryCharge(
                    $subtotal,
                    $areaId,
                    $pointId,
                    [
                        'is_cod' => ($paymentMethod === 'cash'),
                        'is_express' => $isExpress,
                        'weight_kg' => $totalWeightKg
                    ]
                );

                // Spend-More Promotional Offers Calculation
                $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, Lang::locale());
                $milestoneDiscount = floatval($spendMoreOffers['discount_amount'] ?? 0);

                // Coupon Code Verification & Calculation
                $couponCode = strtoupper(trim($_POST['coupon_code'] ?? ''));
                $couponDiscount = 0.00;
                $customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null;
                if (!empty($couponCode)) {
                    $claimedDiscount = floatval($_POST['coupon_discount'] ?? 0);
                    
                    // 1. Validate with Database Coupon Model
                    try {
                        $couponModel = new \Models\Coupon();
                        $val = $couponModel->validateCoupon($couponCode, $subtotal, $customerId);
                        if ($val['valid']) {
                            $couponDiscount = floatval($val['discount']);
                        }
                    } catch (\Throwable $e) {
                        error_log("Coupon validation error in placeOrder: " . $e->getMessage());
                    }

                    // 2. Fallback to legacy dictionary if not in DB
                    if ($couponDiscount == 0.00) {
                        if ($couponCode === 'SODAI50') {
                            $couponDiscount = ($subtotal >= 200) ? 50.00 : 0.00;
                        } elseif ($couponCode === 'SODAI10') {
                            $couponDiscount = ($subtotal >= 300) ? min(100.00, round($subtotal * 0.10, 2)) : 0.00;
                        } elseif ($couponCode === 'WELCOME' || $couponCode === 'FAST30') {
                            $couponDiscount = ($subtotal >= 150) ? 30.00 : 0.00;
                        } else {
                            // Check custom settings coupons
                            $activeCouponsSetting = \Models\Setting::getValue('active_coupons', '');
                            $savedCoupons = !empty($activeCouponsSetting) ? json_decode($activeCouponsSetting, true) : [];
                            if (isset($savedCoupons[$couponCode])) {
                                $cp = $savedCoupons[$couponCode];
                                if ($subtotal >= ($cp['min_order'] ?? 0)) {
                                    if (($cp['type'] ?? '') === 'percent') {
                                        $couponDiscount = round(($subtotal * floatval($cp['value'])) / 100, 2);
                                        if (!empty($cp['max_discount'])) $couponDiscount = min($couponDiscount, floatval($cp['max_discount']));
                                    } else {
                                        $couponDiscount = floatval($cp['value']);
                                    }
                                }
                            }
                        }
                    }
                    if ($claimedDiscount > 0 && $couponDiscount == 0) {
                        $couponDiscount = $claimedDiscount; // fallback if validly claimed from active UI
                    }
                }
                
                $totalDiscount = $milestoneDiscount + $couponDiscount;
                $deliveryCharge = $deliveryCalc['final_charge'] ?? 0.00;
                $deliveryDiscount = ($deliveryCalc['discount'] ?? 0.00) + $totalDiscount;
                $originalAmount = $subtotal + floatval($deliveryCalc['base_charge'] ?? $deliveryCharge);
                $totalAmount = max(0, round($subtotal - $totalDiscount + $deliveryCharge, 2));

                // Time slot / delivery instructions
                $selectedSlot = trim($_POST['delivery_slot'] ?? '');
                $riderNote = !empty($selectedSlot) ? "Preferred Window: " . $selectedSlot : null;
                $expressTimeVal = \Models\Setting::getValue('express_delivery_time', '২ ঘন্টা');
                if (empty($expressTimeVal) || $expressTimeVal === '30') $expressTimeVal = '২ ঘন্টা';
                if ($isExpress) {
                    $riderNote = "⚡ EXPRESS {$expressTimeVal} PRIORITY. " . ($riderNote ?? '');
                }

                // Add Free Gift & Perk details to parcel instructions
                $adminNote = null;
                if (!empty($spendMoreOffers['unlocked_gifts'])) {
                    $giftText = "🎁 FREE GIFT: " . implode(', ', $spendMoreOffers['unlocked_gifts']);
                    $riderNote = $giftText . ". " . ($riderNote ?? '');
                    $adminNote = $giftText;
                }
                if (!empty($spendMoreOffers['unlocked_perks'])) {
                    $perkText = "🌟 SPECIAL PERK: " . implode(', ', $spendMoreOffers['unlocked_perks']);
                    $adminNote = ($adminNote ? $adminNote . " | " : "") . $perkText;
                }
                if (!empty($couponCode) && $couponDiscount > 0) {
                    $adminNote = ($adminNote ? $adminNote . " | " : "") . "Coupon: {$couponCode} (-৳{$couponDiscount})";
                }

                $reasonParts = [];
                if ($milestoneDiscount > 0) $reasonParts[] = "Promotional offer discount: ৳" . number_format($milestoneDiscount, 2);
                if ($couponDiscount > 0) $reasonParts[] = "Coupon {$couponCode}: -৳" . number_format($couponDiscount, 2);
                $amountChangeReason = !empty($reasonParts) ? implode(' | ', $reasonParts) : null;

                $this->db->query("INSERT INTO orders (customer_id, area_id, zone_id, point_id, status, total_amount, original_amount, delivery_charge, delivery_discount, amount_changed_by, amount_change_reason, payment_method, rider_note, admin_note, delivery_address, contact_number) VALUES (?, ?, ?, ?, 'pending', ?, ?, ?, ?, 'system', ?, ?, ?, ?, ?, ?)",
                    [$customerId, $areaId, $zoneId, $pointId, $totalAmount, $originalAmount, $deliveryCharge, $deliveryDiscount, $amountChangeReason, $paymentMethod, $riderNote, $adminNote, $address, $phone]);
                $orderId = $pdo->lastInsertId();

                // 3. Create Order Items & Deduct Base Stock
                $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, unit_title, base_qty, quantity, price) VALUES (?, ?, ?, ?, ?, ?)");
                $stmtStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");

                foreach ($cart as $key => $item) {
                    $pid = $item['product_id'] ?? $key;
                    $pCheck = $this->db->query("SELECT availability_status FROM products WHERE id = ?", [$pid])->fetch();
                    if (!$pCheck || !in_array($pCheck['availability_status'] ?? '', ['in_stock', 'available'])) {
                        throw new \Exception("পণ্য '{$item['name']}' বর্তমানে স্টকে নেই বা বিক্রির জন্য প্রস্তুত নয়।");
                    }
                    $qtyOrdered = floatval($item['quantity'] ?? 1);
                    $baseQty = floatval($item['base_qty'] ?? 1.0);
                    $price = floatval($item['price'] ?? 0);
                    $unitTitle = $item['variant_title'] ?? ($item['unit_title'] ?? ($item['selling_unit'] ?? null));
                    if (!empty($item['addon_title'])) {
                        $unitTitle = ($unitTitle ? $unitTitle . ' ' : '') . "[🔪 {$item['addon_title']}]";
                    }
                    if (!empty($item['is_bogo'])) {
                        $unitTitle = ($unitTitle ? $unitTitle . ' ' : '') . "[🎁 BOGO 1+1]";
                    }
                    $qtyMultiplier = !empty($item['is_bogo']) ? 2 : 1;
                    $deductTotal = $baseQty * $qtyOrdered * $qtyMultiplier;

                    $stmtItem->execute([$orderId, $pid, $unitTitle, $baseQty, $qtyOrdered, $price]);
                    $stmtStock->execute([$deductTotal, $pid]);

                    // Record variant offer usage if item had an offer
                    if (!empty($item['variant_offer'])) {
                        \Models\Product::recordVariantOfferUsage(
                            $orderId,
                            $pid,
                            $unitTitle ?? '',
                            $item['variant_offer'],
                            $customerId,
                            $phone
                        );
                    }
                }

                $pdo->commit();
                
                // Record coupon usage and increment stats
                if (!empty($couponCode) && $couponDiscount > 0) {
                    try {
                        $couponModel = new \Models\Coupon();
                        $couponModel->recordUsage($couponCode, $couponDiscount, (int)$orderId, !empty($customerId) ? (int)$customerId : null);
                    } catch (\Throwable $ex) {
                        error_log("Coupon recordUsage error: " . $ex->getMessage());
                    }
                }

                // Auto-assignment happens later in Dispatch now

                // Add tracking log after commit
                try {
                    $trackOrderModel = new \Models\Order();
                    $trackOrderModel->addTrackingLog($orderId, 'pending', 'Consignment created by Customer (Web).');

                    // Notify Customer: New Order Placed
                    $pushModel = new \Models\PushNotification();
                    $pushModel->sendOrderStatusNotification((int)$orderId, 'pending', 'অর্ডার সফলভাবে তৈরি হয়েছে।');
                } catch (\Exception $ex) {}

                // Recalculate Product Demand (On-Demand Feature)
                try {
                    \Models\Product::recalculateDemand();
                } catch (\Exception $ex) {
                    // Fail gracefully
                }

                // Mark incomplete order as converted & track placement
                try {
                    $incOrderModel = new \Models\IncompleteOrder();
                    $incOrderModel->markConverted(session_id(), $orderId);
                    \Core\Tracker::trackAction('place_order', "অর্ডার সম্পন্ন করেছেন: #{$orderId} (৳" . number_format($totalAmount, 2) . ")", [
                        'order_id' => $orderId,
                        'total_amount' => $totalAmount
                    ]);
                } catch (\Exception $ex) {}

                // Send Meta Conversions API (CAPI) Server-Side Purchase Event with Event Deduplication
                $eventId = 'order_' . $orderId . '_' . time();
                $_SESSION['last_order_event_id'] = $eventId;
                try {
                    if (class_exists('\Core\FacebookPixelService') && \Core\FacebookPixelService::isEnabled() && \Core\FacebookPixelService::isTrackPurchaseEnabled()) {
                        \Core\FacebookPixelService::sendCapiEvent('Purchase', [
                            'value' => (float)$totalAmount,
                            'currency' => 'BDT',
                            'order_id' => (string)$orderId,
                            'content_name' => "Order #{$orderId}",
                            'content_type' => 'product'
                        ], [
                            'phone' => $phone ?? '',
                            'name' => $customerName ?? '',
                            'email' => $email ?? ''
                        ], $eventId);
                    }
                } catch (\Throwable $fbEx) {
                    error_log("Meta CAPI Purchase Event error: " . $fbEx->getMessage());
                }

                // Clear cart
                unset($_SESSION['cart']);

                // Redirect to success
                $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
                header("Location: {$base}/order/success?order_id=" . $orderId);
                exit;

            } catch (\Exception $e) {
                $pdo->rollBack();
                die("Order placement failed: " . $e->getMessage());
            }
        }
    }

    public function fastOrder() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        header('Content-Type: application/json');

        $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
        $cart = $_SESSION['cart'] ?? [];

        if (empty($cart)) {
            echo json_encode(['status' => 'error', 'message' => 'আপনার কার্ট ফাঁকা রয়েছে। পণ্য যোগ করে অর্ডার করুন।']);
            exit;
        }

        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: $_POST;

        $name = trim($input['name'] ?? '');
        $phone = trim($input['phone'] ?? '');
        $address = trim($input['address'] ?? '');
        $note = trim($input['note'] ?? '');

        if (empty($name) || empty($phone) || empty($address)) {
            echo json_encode(['status' => 'error', 'message' => 'অনুগ্রহ করে আপনার নাম, মোবাইল নম্বর এবং সম্পূর্ণ ডেলিভারি ঠিকানা লিখুন।']);
            exit;
        }

        $corePhone = \Models\Customer::extractCorePhone($phone);
        if (!$corePhone) {
            echo json_encode(['status' => 'error', 'message' => 'অনুগ্রহ করে সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।']);
            exit;
        }

        try {
            $pdo = $this->db->getConnection();
            $pdo->beginTransaction();

            $customerId = $_SESSION['customer_id'] ?? null;
            $customer = null;

            if ($customerId) {
                $stmt = $this->db->query("SELECT * FROM customers WHERE id = ?", [$customerId]);
                $customer = $stmt->fetch();
            }

            if (!$customer) {
                $customerModel = new \Models\Customer();
                $customer = $customerModel->findByPhone($phone);

                if ($customer) {
                    $customerId = $customer['id'];
                    $_SESSION['customer_id'] = $customerId;
                    if (empty($customer['address_details'])) {
                        $this->db->query("UPDATE customers SET address_details = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?", [$address, $name, $customerId]);
                    }
                } else {
                    $dummyPass = password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT);
                    $savedPhone = \Models\Customer::formatWithCountryCode($phone) ?? ('+88' . $corePhone);
                    $uniqueCode = 'CUST' . time() . rand(10, 99);
                    $this->db->query("INSERT INTO customers (unique_code, name, phone, address_details, password, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                        [$uniqueCode, $name, $savedPhone, $address, $dummyPass]);
                    $customerId = $pdo->lastInsertId();
                    $_SESSION['customer_id'] = $customerId;
                }
            } else {
                $customerId = $customer['id'];
                $this->db->query("UPDATE customers SET address_details = ?, name = ? WHERE id = ?", [$address, $name, $customerId]);
            }

            $subtotal = 0;
            $totalWeightKg = 0;
            foreach ($cart as $item) {
                $subtotal += floatval($item['price']) * floatval($item['quantity'] ?? 1);
                $totalWeightKg += floatval($item['base_qty'] ?? 1.0) * floatval($item['quantity'] ?? 1);
            }

            $areaId = $customer['area_id'] ?? null;
            $zoneId = $customer['zone_id'] ?? null;
            $pointId = $customer['point_id'] ?? null;

            $deliveryCalc = \Models\Setting::calculateDeliveryCharge(
                $subtotal,
                $areaId,
                $pointId,
                ['is_cod' => true, 'weight_kg' => $totalWeightKg]
            );

            $spendMoreOffers = \Models\Setting::getSpendMoreOffersData($subtotal, Lang::locale());
            $milestoneDiscount = floatval($spendMoreOffers['discount_amount'] ?? 0);

            $deliveryCharge = $deliveryCalc['final_charge'] ?? 0.00;
            $deliveryDiscount = ($deliveryCalc['discount'] ?? 0.00) + $milestoneDiscount;
            $originalAmount = $subtotal + floatval($deliveryCalc['base_charge'] ?? $deliveryCharge);
            $totalAmount = max(0, round($subtotal - $milestoneDiscount + $deliveryCharge, 2));

            $riderNote = "⚡ 1-CLICK FAST COD. " . ($note ? "Note: {$note}. " : "");
            $adminNote = "⚡ 1-Click Fast Cash on Delivery";
            if (!empty($spendMoreOffers['unlocked_gifts'])) {
                $giftText = "🎁 FREE GIFT: " . implode(', ', $spendMoreOffers['unlocked_gifts']);
                $riderNote = $giftText . ". " . $riderNote;
                $adminNote .= " | " . $giftText;
            }

            $this->db->query("INSERT INTO orders (customer_id, area_id, zone_id, point_id, status, total_amount, original_amount, delivery_charge, delivery_discount, amount_changed_by, amount_change_reason, payment_method, rider_note, admin_note, delivery_address, contact_number) VALUES (?, ?, ?, ?, 'pending', ?, ?, ?, ?, 'system', ?, 'cash', ?, ?, ?, ?)",
                [$customerId, $areaId, $zoneId, $pointId, $totalAmount, $originalAmount, $deliveryCharge, $deliveryDiscount, '1-Click Fast Order', $riderNote, $adminNote, $address, $cleanPhone]);
            $orderId = $pdo->lastInsertId();

            $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, unit_title, base_qty, quantity, price) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");

            foreach ($cart as $key => $item) {
                $pid = $item['product_id'] ?? $key;
                $qty = floatval($item['quantity'] ?? 1);
                $price = floatval($item['price'] ?? 0);
                $unitTitle = $item['variant_title'] ?? ($item['unit_title'] ?? ($item['selling_unit'] ?? ''));
                $baseQty = floatval($item['base_qty'] ?? 1.0);

                if (!empty($item['addon_title'])) {
                    $unitTitle = ($unitTitle ? $unitTitle . ' ' : '') . "[🔪 {$item['addon_title']}]";
                }
                if (!empty($item['is_bogo'])) {
                    $unitTitle = ($unitTitle ? $unitTitle . ' ' : '') . "[🎁 BOGO 1+1]";
                }

                $stmtItem->execute([$orderId, $pid, $unitTitle, $baseQty, $qty, $price]);
                $stmtStock->execute([$qty * $baseQty, $pid]);

                // Record variant offer usage if item had an offer
                if (!empty($item['variant_offer'])) {
                    \Models\Product::recordVariantOfferUsage(
                        $orderId,
                        $pid,
                        $unitTitle ?? '',
                        $item['variant_offer'],
                        $customerId,
                        $cleanPhone
                    );
                }
            }

            try {
                $incOrderModel = new \Models\IncompleteOrder();
                $incOrderModel->markAsConverted($customerId, $orderId);
            } catch (\Exception $ex) {}

            $pdo->commit();
            unset($_SESSION['cart']);

            // Send Realtime Order Status Push Notification to Customer
            try {
                $pushModel = new \Models\PushNotification();
                $pushModel->sendOrderStatusNotification((int)$orderId, 'pending', 'অর্ডার সফলভাবে তৈরি হয়েছে।');
            } catch (\Throwable $ex) {
                error_log("fastOrder notification error: " . $ex->getMessage());
            }

            // Send Meta Conversions API (CAPI) Server-Side Purchase Event with Event Deduplication
            $eventId = 'order_' . $orderId . '_' . time();
            $_SESSION['last_order_event_id'] = $eventId;
            try {
                if (class_exists('\Core\FacebookPixelService') && \Core\FacebookPixelService::isEnabled() && \Core\FacebookPixelService::isTrackPurchaseEnabled()) {
                    \Core\FacebookPixelService::sendCapiEvent('Purchase', [
                        'value' => (float)$totalAmount,
                        'currency' => 'BDT',
                        'order_id' => (string)$orderId,
                        'content_name' => "Order #{$orderId}",
                        'content_type' => 'product'
                    ], [
                        'phone' => $cleanPhone ?? ($phone ?? ''),
                        'name' => $name ?? '',
                        'address' => $address ?? ''
                    ], $eventId);
                }
            } catch (\Throwable $fbEx) {
                error_log("Meta CAPI fastOrder Purchase error: " . $fbEx->getMessage());
            }

            echo json_encode([
                'status' => 'success',
                'order_id' => $orderId,
                'message' => 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!',
                'redirect' => $base . '/order/success?order_id=' . $orderId
            ]);
            exit;

        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode(['status' => 'error', 'message' => 'অর্ডার করতে সমস্যা হয়েছে: ' . $e->getMessage()]);
            exit;
        }
    }
    
    public function success() {
        $orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : null;
        $order = null;
        $orderItems = [];
        $crossSellingProducts = [];

        if ($orderId) {
            $orderStmt = $this->db->query("SELECT * FROM orders WHERE id = :id LIMIT 1", ['id' => $orderId]);
            $order = $orderStmt->fetch();
            if ($order) {
                $itemsStmt = $this->db->query("
                    SELECT oi.*, p.category_id, p.image_path, p.name as product_name, p.selling_unit, p.base_unit
                    FROM order_items oi
                    LEFT JOIN products p ON oi.product_id = p.id
                    WHERE oi.order_id = :order_id
                ", ['order_id' => $orderId]);
                $orderItems = $itemsStmt->fetchAll();
            }
        }

        // Collect category IDs and product IDs to exclude from recommendations
        $excludeIds = [0];
        $categoryIds = [];
        if (!empty($orderItems)) {
            foreach ($orderItems as $item) {
                if (!empty($item['product_id'])) $excludeIds[] = (int)$item['product_id'];
                if (!empty($item['category_id'])) $categoryIds[] = (int)$item['category_id'];
            }
        }
        $categoryIds = array_unique(array_filter($categoryIds));
        $excludePlaceholders = implode(',', array_map('intval', array_unique($excludeIds)));

        // 1. First fetch products from related categories of purchased items
        if (!empty($categoryIds)) {
            $catPlaceholders = implode(',', array_map('intval', $categoryIds));
            $sql = "SELECT p.*, c.name as category_name 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.availability_status IN ('in_stock', 'available') 
                      AND p.id NOT IN ($excludePlaceholders)
                      AND p.category_id IN ($catPlaceholders)
                    ORDER BY (p.regular_price - p.sell_price) DESC, p.id DESC
                    LIMIT 8";
            $crossSellingProducts = $this->db->query($sql)->fetchAll();
        }

        // 2. If fewer than 8 items found, top up with deals or top in-stock products
        if (count($crossSellingProducts) < 8) {
            $existingCrossIds = array_merge($excludeIds, array_column($crossSellingProducts, 'id'));
            $existingPlaceholders = implode(',', array_map('intval', array_unique($existingCrossIds)));
            $needed = 8 - count($crossSellingProducts);
            $sql = "SELECT p.*, c.name as category_name 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.availability_status IN ('in_stock', 'available') 
                      AND p.id NOT IN ($existingPlaceholders)
                    ORDER BY 
                      (CASE WHEN p.regular_price IS NOT NULL AND p.regular_price > p.sell_price THEN 0 ELSE 1 END),
                      (p.regular_price - p.sell_price) DESC, 
                      p.id DESC
                    LIMIT $needed";
            $topProducts = $this->db->query($sql)->fetchAll();
            $crossSellingProducts = array_merge($crossSellingProducts, $topProducts);
        }

        return View::render('shop/success', [
            'orderId' => $orderId,
            'order' => $order,
            'orderItems' => $orderItems,
            'crossSellingProducts' => $crossSellingProducts
        ]);
    }

    public function setLanguage() {
        $lang = $_POST['lang'] ?? $_GET['lang'] ?? 'bn';
        if (!in_array($lang, ['en', 'bn'])) {
            $lang = 'bn';
        }
        Lang::setLocale($lang);
        
        // Redirect back to previous page
        $referer = $_SERVER['HTTP_REFERER'] ?? '/sodai-dorkar/public/';
        // Remove any existing lang param from referer
        $referer = preg_replace('/([?&])lang=[^&]+/', '', $referer);
        header('Location: ' . $referer);
        exit;
    }

    public function cartData() {
        header('Content-Type: application/json');
        $cart = $_SESSION['cart'] ?? [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $cartCount = 0;
        $cartTotal = 0;
        foreach ($cart as $item) {
            $cartCount += $item['quantity'];
            $cartTotal += $item['price'] * $item['quantity'];
        }
        echo json_encode([
            'status' => 'success',
            'cart_count' => $cartCount,
            'cart_total' => $cartTotal,
            'cart' => $cart
        ]);
        exit;
    }

    public function getZones() {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $areaId = (int)($_GET['area_id'] ?? 0);
        if (!$areaId) {
            echo json_encode([]);
            exit;
        }
        $zones = \Core\Cache::remember('zones_area_' . $areaId, 600, function () use ($areaId) {
            return $this->db->query("SELECT id, name FROM zones WHERE area_id = ? ORDER BY name ASC", [$areaId])->fetchAll();
        }, 'catalog');
        echo json_encode($zones);
        exit;
    }

    public function getPoints() {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $zoneId = (int)($_GET['zone_id'] ?? 0);
        if (!$zoneId) {
            echo json_encode([]);
            exit;
        }
        $points = \Core\Cache::remember('points_zone_' . $zoneId, 600, function () use ($zoneId) {
            return $this->db->query("SELECT id, name FROM points WHERE zone_id = ? ORDER BY name ASC", [$zoneId])->fetchAll();
        }, 'catalog');
        echo json_encode($points);
        exit;
    }

    public static function expandSearchTerms(string $q): array {
        $q = trim($q);
        if ($q === '') return [];
        $terms = [$q];
        $lower = mb_strtolower($q);

        $dictionary = [
            'dim' => 'ডিম', 'deem' => 'ডিম', 'egg' => 'ডিম', 'ডিম' => 'dim',
            'tel' => 'তেল', 'oil' => 'তেল', 'soyabean' => 'সয়াবিন', 'সয়াবিন' => 'soyabean', 'সরিষা' => 'mustard',
            'peyaj' => 'পেঁয়াজ', 'piyaj' => 'পেঁয়াজ', 'peaj' => 'পেঁয়াজ', 'onion' => 'পেঁয়াজ', 'পেঁয়াজ' => 'onion', 'পিঁয়াজ' => 'onion',
            'alu' => 'আলু', 'aloo' => 'আলু', 'potato' => 'আলু', 'আলু' => 'potato',
            'chal' => 'চাল', 'chaal' => 'চাল', 'chawl' => 'চাল', 'rice' => 'চাল', 'চাল' => 'rice',
            'roshun' => 'রসুন', 'roshon' => 'রসুন', 'garlic' => 'রসুন', 'রসুন' => 'garlic',
            'ada' => 'আদা', 'ginger' => 'আদা', 'আদা' => 'ginger',
            'dal' => 'ডাল', 'daal' => 'ডাল', 'lentil' => 'ডাল', 'ডাল' => 'dal',
            'chini' => 'চিনি', 'sugar' => 'চিনি', 'চিনি' => 'sugar',
            'lobon' => 'লবণ', 'nobon' => 'লবণ', 'salt' => 'লবণ', 'লবণ' => 'salt',
            'mach' => 'মাছ', 'maach' => 'মাছ', 'fish' => 'মাছ', 'মাছ' => 'fish',
            'mangsho' => 'মাংস', 'goru' => 'গরু', 'beef' => 'গরু', 'meat' => 'মাংস', 'মাংস' => 'meat',
            'murgi' => 'মুরগি', 'chicken' => 'মুরগি', 'মুরগি' => 'chicken',
            'dudh' => 'দুধ', 'dud' => 'দুধ', 'milk' => 'দুধ', 'দুধ' => 'milk',
            'ata' => 'আটা', 'aata' => 'আটা', 'flour' => 'আটা', 'আটা' => 'flour',
            'moyda' => 'ময়দা', 'maida' => 'ময়দা', 'ময়দা' => 'flour',
            'morich' => 'মরিচ', 'chili' => 'মরিচ', 'chilli' => 'মরিচ', 'মরিচ' => 'chili',
            'holud' => 'হলুদ', 'haldi' => 'হলুদ', 'turmeric' => 'হলুদ', 'হলুদ' => 'turmeric',
            'dhonia' => 'ধনিয়া', 'coriander' => 'ধনিয়া', 'ধনিয়া' => 'coriander',
            'jira' => 'জিরা', 'zeera' => 'জিরা', 'cumin' => 'জিরা', 'জিরা' => 'cumin',
            'sabun' => 'সাবান', 'soap' => 'সাবান', 'সাবান' => 'soap',
            'shampoo' => 'শ্যাম্পু', 'শ্যাম্পু' => 'shampoo',
            'cha' => 'চা', 'tea' => 'চা', 'চা' => 'tea',
            'pani' => 'পানি', 'water' => 'পানি', 'পানি' => 'water',
            'biscuit' => 'বিস্কুট', 'cookies' => 'বিস্কুট', 'বিস্কুট' => 'biscuit',
            'ghee' => 'ঘি', 'ঘি' => 'ghee',
            'modhu' => 'মধু', 'honey' => 'মধু', 'মধু' => 'honey',
        ];

        $words = preg_split('/\s+/u', $lower);
        foreach ($words as $w) {
            if (isset($dictionary[$w])) {
                $terms[] = $dictionary[$w];
            }
        }
        foreach ($dictionary as $enKey => $bnVal) {
            if (mb_strlen($enKey) >= 4) {
                if (mb_strpos($lower, $enKey) !== false && !in_array($bnVal, $terms)) {
                    $terms[] = $bnVal;
                }
            }
        }
        return array_values(array_unique(array_filter($terms)));
    }

    public function apiSearch() {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $q = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 1) {
            echo json_encode(['results' => []]);
            exit;
        }

        $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
        $terms = self::expandSearchTerms($q);
        $clauses = [];
        $params = [];
        foreach ($terms as $t) {
            $clauses[] = "(p.name LIKE ? OR p.sku LIKE ? OR p.tags LIKE ?)";
            $params[] = "%{$t}%";
            $params[] = "%{$t}%";
            $params[] = "%{$t}%";
        }
        $whereSql = !empty($clauses) ? "(" . implode(' OR ', $clauses) . ")" : "1=1";

        $sql = "SELECT p.id, p.name, p.sell_price, p.regular_price, p.image_path, p.base_unit, c.name as category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.availability_status IN ('in_stock', 'available')
                AND {$whereSql}
                ORDER BY p.name ASC
                LIMIT 8";
        $stmt = $this->db->query($sql, $params);
        $rows = $stmt->fetchAll();

        $results = [];
        foreach ($rows as $r) {
            $img = \Models\Product::getImageUrl($r['image_path'] ?? '', $base);
            $results[] = [
                'id' => (int)$r['id'],
                'name' => $r['name'],
                'sell_price' => (float)$r['sell_price'],
                'regular_price' => $r['regular_price'] !== null ? (float)$r['regular_price'] : null,
                'image' => $img,
                'category' => $r['category_name'] ?? '',
                'url' => $base . '/product?id=' . $r['id']
            ];
        }

        echo json_encode(['results' => $results]);
        exit;
    }

    public function applyCoupon() {
        header('Content-Type: application/json');
        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: $_POST;
        $code = strtoupper(trim($input['code'] ?? ''));
        $subtotal = floatval($input['subtotal'] ?? 0);
        $customerId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null;

        if (empty($code)) {
            echo json_encode(['success' => false, 'message' => 'অনুগ্রহ করে কুপন কোড লিখুন।']);
            exit;
        }

        // 1. Try DB-backed Coupon Model
        try {
            $couponModel = new \Models\Coupon();
            $res = $couponModel->validateCoupon($code, $subtotal, $customerId);
            if ($res['valid']) {
                echo json_encode([
                    'success' => true,
                    'code' => $res['coupon']['code'] ?? $code,
                    'discount' => floatval($res['discount']),
                    'description' => $res['coupon']['title'] ?? '',
                    'message' => $res['message']
                ]);
                exit;
            } elseif ($res['message'] !== "অকার্যকর কুপন কোড: '{$code}'") {
                // If the coupon exists in DB but failed validation (e.g., min order, expired, usage limit)
                echo json_encode([
                    'success' => false,
                    'message' => $res['message']
                ]);
                exit;
            }
        } catch (\Throwable $e) {
            error_log("ShopController::applyCoupon model error: " . $e->getMessage());
        }

        // 2. Fallback to settings / standard dictionary if not found in DB
        $activeCouponsSetting = \Models\Setting::getValue('active_coupons', '');
        $couponsList = !empty($activeCouponsSetting) ? json_decode($activeCouponsSetting, true) : [];

        // Built-in standard coupons
        $couponsList['SODAI50'] = ['type' => 'fixed', 'value' => 50, 'min_order' => 200, 'desc' => '৳৫০ বিশেষ মূল্যছাড়'];
        $couponsList['SODAI10'] = ['type' => 'percent', 'value' => 10, 'max_discount' => 100, 'min_order' => 300, 'desc' => '১০% মূল্যছাড় (সর্বোচ্চ ৳১০০)'];
        $couponsList['WELCOME'] = ['type' => 'fixed', 'value' => 30, 'min_order' => 150, 'desc' => 'ওয়েলকাম কুপন ৳৩০ মূল্যছাড়'];
        $couponsList['FAST30']  = ['type' => 'fixed', 'value' => 30, 'min_order' => 200, 'desc' => 'সুপার ফাস্ট ডেলিভারি কুপন ৳৩০'];

        if (!isset($couponsList[$code])) {
            echo json_encode(['success' => false, 'message' => "অকার্যকর কুপন কোড: '{$code}'"]);
            exit;
        }

        $coupon = $couponsList[$code];
        if ($subtotal < ($coupon['min_order'] ?? 0)) {
            echo json_encode([
                'success' => false, 
                'message' => "এই কুপনটি ব্যবহার করতে সর্বনিম্ন ৳" . number_format($coupon['min_order']) . " অর্ডারের প্রয়োজন।"
            ]);
            exit;
        }

        $discount = 0;
        if (($coupon['type'] ?? '') === 'percent') {
            $discount = round(($subtotal * floatval($coupon['value'])) / 100, 2);
            if (!empty($coupon['max_discount'])) {
                $discount = min($discount, floatval($coupon['max_discount']));
            }
        } else {
            $discount = floatval($coupon['value']);
        }

        echo json_encode([
            'success' => true,
            'code' => $code,
            'discount' => $discount,
            'description' => $coupon['desc'] ?? '',
            'message' => "অভিনন্দন! কুপন '{$code}' সফলভাবে প্রয়োগ করা হয়েছে (-৳{$discount})।"
        ]);
        exit;
    }

    /**
     * Non-blocking Meta Conversions API (CAPI) proxy endpoint
     */
    public function apiMetaCapi() {
        header('Content-Type: application/json');

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !is_array($input)) {
            $input = $_POST;
        }

        $eventName  = trim($input['event_name'] ?? '');
        $customData = is_array($input['custom_data'] ?? null) ? $input['custom_data'] : [];
        $eventId    = trim($input['event_id'] ?? '');
        $eventUrl   = trim($input['url'] ?? '');

        if (empty($eventName) || !class_exists('\Core\FacebookPixelService') || !\Core\FacebookPixelService::isEnabled()) {
            echo json_encode(['status' => 'skipped', 'message' => 'Pixel disabled']);
            exit;
        }

        if ($eventName === 'PageView' && !\Core\FacebookPixelService::isTrackPageViewEnabled()) {
            echo json_encode(['status' => 'disabled']);
            exit;
        }
        if ($eventName === 'ViewContent' && !\Core\FacebookPixelService::isTrackViewContentEnabled()) {
            echo json_encode(['status' => 'disabled']);
            exit;
        }
        if ($eventName === 'AddToCart' && !\Core\FacebookPixelService::isTrackAddToCartEnabled()) {
            echo json_encode(['status' => 'disabled']);
            exit;
        }
        if ($eventName === 'InitiateCheckout' && !\Core\FacebookPixelService::isTrackInitiateCheckoutEnabled()) {
            echo json_encode(['status' => 'disabled']);
            exit;
        }
        if ($eventName === 'Purchase' && !\Core\FacebookPixelService::isTrackPurchaseEnabled()) {
            echo json_encode(['status' => 'disabled']);
            exit;
        }

        $userData = [
            'phone' => $_SESSION['customer_phone'] ?? '',
            'name'  => $_SESSION['customer_name'] ?? '',
            'email' => $_SESSION['customer_email'] ?? ''
        ];

        $result = \Core\FacebookPixelService::sendCapiEvent($eventName, $customData, $userData, $eventId ?: null, $eventUrl ?: null);
        echo json_encode($result);
        exit;
    }
}
