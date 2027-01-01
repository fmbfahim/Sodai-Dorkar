<?php

namespace Controllers;

use Core\View;
use Core\Database;
use Core\Middleware;
use Core\Security;
use Core\Cache;
use Core\FacebookPixelService;
use Models\LandingPage;

class LandingPageController
{
    private $db;
    private $model;

    public function __construct()
    {
        $config = require __DIR__ . '/../../config/database.php';
        $this->db = new Database($config);
        $this->model = new LandingPage();
    }

    private function baseUrl(): string
    {
        return (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
    }

    private function uploadDir(): string
    {
        return dirname(__DIR__, 2) . '/public/uploads/landing_pages';
    }

    private function makeOrderToken(int $orderId, int $lpId): string
    {
        $secret = $_SESSION['csrf_token'] ?? 'sohoz_lp_secret_key_v1';
        // Use a stable app-level secret derived from DB config so link works even across tabs
        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $appKey = hash('sha256', ($config['password'] ?? '') . '|' . ($config['dbname'] ?? 'sodai') . '|lp_thankyou_v1');
        return hash_hmac('sha256', $orderId . ':' . $lpId, $appKey);
    }

    /**
     * Save a single uploaded image from $_FILES[$field]
     */
    private function uploadSingleImage(string $field, string $prefix = 'lp'): ?string
    {
        if (empty($_FILES[$field]) || !isset($_FILES[$field]['error']) || (int)$_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        $saved = Security::saveUploadedImage($_FILES[$field], $this->uploadDir(), $prefix, 6291456);
        return $saved ? '/uploads/landing_pages/' . $saved : null;
    }

    /**
     * Save indexed uploaded file from multi-row array input $_FILES[$field]['...'][$index]
     */
    private function uploadIndexedImage(string $field, $index, string $prefix = 'lp'): ?string
    {
        if (empty($_FILES[$field]) || !isset($_FILES[$field]['error'][$index])) {
            return null;
        }
        if ((int)$_FILES[$field]['error'][$index] !== UPLOAD_ERR_OK) {
            return null;
        }
        $single = [
            'name'     => $_FILES[$field]['name'][$index] ?? '',
            'type'     => $_FILES[$field]['type'][$index] ?? '',
            'tmp_name' => $_FILES[$field]['tmp_name'][$index] ?? '',
            'error'    => $_FILES[$field]['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $_FILES[$field]['size'][$index] ?? 0,
        ];
        $saved = Security::saveUploadedImage($single, $this->uploadDir(), $prefix, 6291456);
        return $saved ? '/uploads/landing_pages/' . $saved : null;
    }

    /**
     * Extract & validate builder POST payload (shared by store & update)
     */
    private function buildPayloadFromRequest(?int $existingId = null): array
    {
        $title        = trim($_POST['title'] ?? '');
        $rawSlug      = trim($_POST['slug'] ?? '');
        $heroHeadline = trim($_POST['hero_headline'] ?? '');

        if ($title === '') {
            $title = $heroHeadline !== '' ? $heroHeadline : ('ক্যাম্পেইন ' . date('d-m-Y'));
        }
        if ($heroHeadline === '') {
            $heroHeadline = $title;
        }
        if ($rawSlug === '') {
            $rawSlug = 'offer-' . time();
        }
        $slug = LandingPage::sanitizeSlug($rawSlug, $existingId);

        // 1. Hero Images (keep existing non-removed images + append newly uploaded multiple images)
        $heroImages = [];
        $existingHeroImages = $_POST['existing_hero_images'] ?? [];
        if (is_array($existingHeroImages)) {
            foreach ($existingHeroImages as $img) {
                $img = trim((string)$img);
                if ($img !== '') {
                    $heroImages[] = $img;
                }
            }
        }
        if (!empty($_FILES['hero_images_files']) && is_array($_FILES['hero_images_files']['name'] ?? null)) {
            foreach ($_FILES['hero_images_files']['name'] as $idx => $name) {
                $saved = $this->uploadIndexedImage('hero_images_files', $idx, 'lp_hero');
                if ($saved) {
                    $heroImages[] = $saved;
                }
            }
        }

        // 2. Hero Video URL + Custom Video Thumbnail (editable/removable anytime)
        $heroVideoUrl = trim($_POST['hero_video_url'] ?? '');
        $heroVideoThumb = trim($_POST['existing_hero_video_thumbnail'] ?? '');
        if (!empty($_POST['remove_hero_video_thumbnail'])) {
            $heroVideoThumb = '';
        }
        $uploadedHeroThumb = $this->uploadSingleImage('hero_video_thumbnail_file', 'lp_vthumb');
        if ($uploadedHeroThumb) {
            $heroVideoThumb = $uploadedHeroThumb;
        }

        // 3. Variants (with per-variant special pricing & zone delivery fees + default selection)
        $variants = [];
        $vLabels      = $_POST['variant_label'] ?? [];
        $vSubtitles   = $_POST['variant_subtitle'] ?? [];
        $vBaseQtys    = $_POST['variant_base_qty'] ?? [];
        $vPrices      = $_POST['variant_price'] ?? [];
        $vRegPrices   = $_POST['variant_regular_price'] ?? [];
        $vBadges      = $_POST['variant_badge'] ?? [];
        $vInsideFees  = $_POST['variant_inside_fee'] ?? [];
        $vOutsideFees = $_POST['variant_outside_fee'] ?? [];
        $defaultIdx   = isset($_POST['variant_default_idx']) ? (int)$_POST['variant_default_idx'] : 0;

        if (is_array($vLabels)) {
            $idxCounter = 0;
            foreach ($vLabels as $i => $lbl) {
                $lbl = trim((string)$lbl);
                if ($lbl === '') {
                    continue;
                }
                $price = max(0, (float)($vPrices[$i] ?? 0));
                $regPrice = max(0, (float)($vRegPrices[$i] ?? 0));
                $variants[] = [
                    'label'         => $lbl,
                    'subtitle'      => trim((string)($vSubtitles[$i] ?? '')),
                    'base_qty'      => max(0.01, (float)($vBaseQtys[$i] ?? 1)),
                    'price'         => $price,
                    'regular_price' => $regPrice,
                    'badge'         => trim((string)($vBadges[$i] ?? '')),
                    'is_default'    => ((int)$i === $defaultIdx),
                    'inside_fee'    => max(0, (float)($vInsideFees[$i] ?? 0)),
                    'outside_fee'   => max(0, (float)($vOutsideFees[$i] ?? 0)),
                ];
                $idxCounter++;
            }
        }
        // Guarantee at least one default variant if variants exist
        if (!empty($variants)) {
            $hasDefault = false;
            foreach ($variants as $v) {
                if (!empty($v['is_default'])) {
                    $hasDefault = true;
                    break;
                }
            }
            if (!$hasDefault) {
                $variants[0]['is_default'] = true;
            }
        }

        // 4. Cross-Sell / Extra Add-on Products (with product thumbnail image)
        $crossSells = [];
        $csProductIds = $_POST['cs_product_id'] ?? [];
        $csNames      = $_POST['cs_name'] ?? [];
        $csSubtitles  = $_POST['cs_subtitle'] ?? [];
        $csPrices     = $_POST['cs_price'] ?? [];
        $csRegPrices  = $_POST['cs_regular_price'] ?? [];
        $csExistImgs  = $_POST['cs_existing_image'] ?? [];

        if (is_array($csNames)) {
            foreach ($csNames as $i => $csName) {
                $csName = trim((string)$csName);
                if ($csName === '') {
                    continue;
                }
                $img = trim((string)($csExistImgs[$i] ?? ''));
                $uploadedCsImg = $this->uploadIndexedImage('cs_image_file', $i, 'lp_addon');
                if ($uploadedCsImg) {
                    $img = $uploadedCsImg;
                }
                $crossSells[] = [
                    'product_id'    => !empty($csProductIds[$i]) ? (int)$csProductIds[$i] : null,
                    'name'          => $csName,
                    'subtitle'      => trim((string)($csSubtitles[$i] ?? '')),
                    'price'         => max(0, (float)($csPrices[$i] ?? 0)),
                    'regular_price' => max(0, (float)($csRegPrices[$i] ?? 0)),
                    'image'         => $img,
                ];
            }
        }

        // 5. Benefits Grid (icon, title, desc)
        $benefits = [];
        $bIcons  = $_POST['benefit_icon'] ?? [];
        $bTitles = $_POST['benefit_title'] ?? [];
        $bDescs  = $_POST['benefit_desc'] ?? [];
        if (is_array($bTitles)) {
            foreach ($bTitles as $i => $bTitle) {
                $bTitle = trim((string)$bTitle);
                if ($bTitle === '') {
                    continue;
                }
                $benefits[] = [
                    'icon'  => trim((string)($bIcons[$i] ?? '✅')) ?: '✅',
                    'title' => $bTitle,
                    'desc'  => trim((string)($bDescs[$i] ?? '')),
                ];
            }
        }

        // 6. Customer Reviews (each supports Photo, Video URL [YouTube/MP4], Custom Video Thumbnail, or BOTH — changeable/removable anytime)
        $reviews = [];
        $rNames         = $_POST['review_name'] ?? [];
        $rLocations     = $_POST['review_location'] ?? [];
        $rRatings       = $_POST['review_rating'] ?? [];
        $rTexts         = $_POST['review_text'] ?? [];
        $rExistPhotos   = $_POST['review_existing_image'] ?? [];
        $rRemovePhotos  = $_POST['review_remove_image'] ?? [];
        $rVideoUrls     = $_POST['review_video_url'] ?? [];
        $rExistThumbs   = $_POST['review_existing_video_thumb'] ?? [];
        $rRemoveThumbs  = $_POST['review_remove_video_thumb'] ?? [];

        if (is_array($rNames)) {
            foreach ($rNames as $i => $rName) {
                $rName = trim((string)$rName);
                $rText = trim((string)($rTexts[$i] ?? ''));
                $rVid  = trim((string)($rVideoUrls[$i] ?? ''));
                $photo = trim((string)($rExistPhotos[$i] ?? ''));
                if (!empty($rRemovePhotos[$i])) {
                    $photo = '';
                }
                $uploadedPhoto = $this->uploadIndexedImage('review_image_file', $i, 'lp_rev_img');
                if ($uploadedPhoto) {
                    $photo = $uploadedPhoto;
                }

                $vThumb = trim((string)($rExistThumbs[$i] ?? ''));
                if (!empty($rRemoveThumbs[$i])) {
                    $vThumb = '';
                }
                $uploadedThumb = $this->uploadIndexedImage('review_video_thumb_file', $i, 'lp_rev_thumb');
                if ($uploadedThumb) {
                    $vThumb = $uploadedThumb;
                }

                // Skip completely empty review rows
                if ($rName === '' && $rText === '' && $photo === '' && $rVid === '') {
                    continue;
                }

                $reviews[] = [
                    'name'            => $rName !== '' ? $rName : 'যাচাইকৃত ক্রেতা',
                    'location'        => trim((string)($rLocations[$i] ?? '')),
                    'rating'          => max(1, min(5, (int)($rRatings[$i] ?? 5))),
                    'text'            => $rText,
                    'image'           => $photo,
                    'video_url'       => $rVid,
                    'video_thumbnail' => $vThumb,
                ];
            }
        }

        return [
            'title'                => $title,
            'slug'                 => $slug,
            'product_id'           => !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null,
            'is_active'            => isset($_POST['is_active']) ? 1 : 0,
            'duplicate_block_hours'=> in_array((int)($_POST['duplicate_block_hours'] ?? 48), [0, 24, 48, 72], true) ? (int)($_POST['duplicate_block_hours'] ?? 48) : 48,
            'urgency_text'         => trim($_POST['urgency_text'] ?? ''),
            'countdown_hours'      => max(0, min(72, (int)($_POST['countdown_hours'] ?? 4))),
            'badge_text'           => trim($_POST['badge_text'] ?? ''),
            'hero_headline'        => $heroHeadline,
            'hero_subheadline'     => trim($_POST['hero_subheadline'] ?? ''),
            'cta_text'             => trim($_POST['cta_text'] ?? 'এখনই অর্ডার করুন') ?: 'এখনই অর্ডার করুন',
            'hotline_phone'        => trim($_POST['hotline_phone'] ?? ''),
            'whatsapp_phone'       => trim($_POST['whatsapp_phone'] ?? ''),
            'hero_images'          => $heroImages,
            'hero_video_url'       => $heroVideoUrl,
            'hero_video_thumbnail' => $heroVideoThumb,
            'hero_badge_left'      => trim($_POST['hero_badge_left'] ?? ''),
            'hero_badge_right'     => trim($_POST['hero_badge_right'] ?? ''),
            'selection_mode'       => in_array($_POST['selection_mode'] ?? 'single', ['single', 'multi'], true) ? $_POST['selection_mode'] : 'single',
            'variants'             => $variants,
            'cross_sells'          => $crossSells,
            'benefits'             => $benefits,
            'reviews'              => $reviews,
            'zone1_name'           => trim($_POST['zone1_name'] ?? 'চাঁদপুর সদরের মধ্যে') ?: 'চাঁদপুর সদরের মধ্যে',
            'zone1_subtitle'       => trim($_POST['zone1_subtitle'] ?? ''),
            'zone1_default_fee'    => max(0, (float)($_POST['zone1_default_fee'] ?? 40)),
            'zone2_name'           => trim($_POST['zone2_name'] ?? 'চাঁদপুর সদরের বাহিরে') ?: 'চাঁদপুর সদরের বাহিরে',
            'zone2_subtitle'       => trim($_POST['zone2_subtitle'] ?? ''),
            'zone2_default_fee'    => max(0, (float)($_POST['zone2_default_fee'] ?? 80)),
            'thank_you_title'      => trim($_POST['thank_you_title'] ?? 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!'),
            'thank_you_message'    => trim($_POST['thank_you_message'] ?? ''),
            'delivery_notice_text' => trim($_POST['delivery_notice_text'] ?? ''),
            'custom_pixel_id'      => preg_replace('/[^0-9]/', '', (string)($_POST['custom_pixel_id'] ?? '')),
            'theme_color'          => in_array($_POST['theme_color'] ?? 'emerald', ['emerald', 'amber', 'rose', 'blue'], true) ? $_POST['theme_color'] : 'emerald',
        ];
    }

    // ══════════════════════════════════════════════════════════════════
    // ADMIN ROUTES
    // ══════════════════════════════════════════════════════════════════

    public function adminIndex()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $pages = $this->model->all();
        $pixelStats = $this->model->getPixelStats(null, 7);

        $pixelInfo = [
            'enabled'         => FacebookPixelService::isEnabled(),
            'pixel_id'        => FacebookPixelService::getPixelId(),
            'has_capi_token'  => !empty(FacebookPixelService::getCapiToken()),
            'test_event_code' => FacebookPixelService::getTestEventCode(),
        ];

        return View::render('admin/landing_pages/index', [
            'title'            => 'ল্যান্ডিং পেজ বিল্ডার (FB Sales Funnel)',
            'pages'            => $pages,
            'pixelStats'       => $pixelStats,
            'pixelInfo'        => $pixelInfo,
            'pendingCallbacks' => $this->model->countPendingCallbacks(),
        ]);
    }

    public function adminCreate()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $products = $this->db->query("SELECT id, name, sell_price, regular_price, image_path, base_unit, selling_unit, unit_variants_json FROM products WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY name ASC")->fetchAll();
        $hotline = '';
        try {
            $hotline = \Models\Setting::get('store_phone') ?: \Models\Setting::get('contact_phone') ?: '';
        } catch (\Throwable $e) {
        }

        return View::render('admin/landing_pages/form', [
            'title'         => 'নতুন ল্যান্ডিং পেজ তৈরি করুন',
            'page'          => null,
            'products'      => $products,
            'defaultPhone'  => $hotline,
            'globalPixelId' => FacebookPixelService::getPixelId(),
            'hasCapiToken'  => !empty(FacebookPixelService::getCapiToken()),
        ]);
    }

    public function adminStore()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $payload = $this->buildPayloadFromRequest(null);
        $id = $this->model->create($payload);
        $_SESSION['success'] = "ল্যান্ডিং পেজ \"{$payload['title']}\" সফলভাবে তৈরি হয়েছে! লিংক: /lp/{$payload['slug']}";
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/edit?id=' . $id);
        exit;
    }

    public function adminEdit()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $id = (int)($_GET['id'] ?? 0);
        $page = $this->model->find($id);
        if (!$page) {
            $_SESSION['error'] = 'ল্যান্ডিং পেজটি খুঁজে পাওয়া যায়নি।';
            header('Location: ' . $this->baseUrl() . '/admin/landing-pages');
            exit;
        }
        $products = $this->db->query("SELECT id, name, sell_price, regular_price, image_path, base_unit, selling_unit, unit_variants_json FROM products WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY name ASC")->fetchAll();

        return View::render('admin/landing_pages/form', [
            'title'         => 'ল্যান্ডিং পেজ এডিট: ' . $page['title'],
            'page'          => $page,
            'products'      => $products,
            'defaultPhone'  => $page['hotline_phone'] ?? '',
            'globalPixelId' => FacebookPixelService::getPixelId(),
            'hasCapiToken'  => !empty(FacebookPixelService::getCapiToken()),
        ]);
    }

    public function adminUpdate()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $id = (int)($_POST['id'] ?? 0);
        $existing = $this->model->find($id);
        if (!$existing) {
            $_SESSION['error'] = 'ল্যান্ডিং পেজটি খুঁজে পাওয়া যায়নি।';
            header('Location: ' . $this->baseUrl() . '/admin/landing-pages');
            exit;
        }

        $payload = $this->buildPayloadFromRequest($id);
        $this->model->update($id, $payload);
        $_SESSION['success'] = "ল্যান্ডিং পেজ \"{$payload['title']}\" সফলভাবে আপডেট হয়েছে!";
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/edit?id=' . $id);
        exit;
    }

    public function adminDelete()
    {
        Middleware::auth(['admin', 'manager']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $this->model->delete($id);
            $_SESSION['success'] = 'ল্যান্ডিং পেজটি মুছে ফেলা হয়েছে।';
        }
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages');
        exit;
    }

    public function adminDuplicate()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $id = (int)($_POST['id'] ?? 0);
        $newId = $this->model->duplicate($id);
        if ($newId) {
            $_SESSION['success'] = 'ল্যান্ডিং পেজের একটি ডুপ্লিকেট কপি তৈরি হয়েছে।';
            header('Location: ' . $this->baseUrl() . '/admin/landing-pages/edit?id=' . $newId);
            exit;
        }
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages');
        exit;
    }

    public function adminToggleStatus()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $this->model->toggleStatus($id);
            $_SESSION['success'] = 'ল্যান্ডিং পেজের স্ট্যাটাস পরিবর্তন হয়েছে।';
        }
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages');
        exit;
    }

    public function adminCreateDemo()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $newId = $this->model->createKhejurRosDemo();
        $_SESSION['success'] = 'রাজশাহীর খাঁটি খেজুরের রস ডেমো ল্যান্ডিং পেজ তৈরি হয়েছে! এখন প্রিভিউ বা এডিট করুন।';
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/edit?id=' . $newId);
        exit;
    }

    /**
     * AJAX: Fetch product variants & image for Builder auto-fill
     */
    public function adminProductVariantsApi()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        header('Content-Type: application/json; charset=utf-8');

        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid product']);
            exit;
        }

        $product = $this->db->query("SELECT id, name, sell_price, regular_price, image_path, base_unit, selling_unit, unit_variants_json FROM products WHERE id = ? LIMIT 1", [$productId])->fetch();
        if (!$product) {
            echo json_encode(['status' => 'error', 'message' => 'Product not found']);
            exit;
        }

        $rawVariants = json_decode($product['unit_variants_json'] ?? '[]', true) ?: [];
        $mapped = [];
        foreach ($rawVariants as $v) {
            $label = trim((string)($v['label'] ?? $v['title'] ?? ''));
            if ($label === '') continue;
            $price = (float)($v['price'] ?? $product['sell_price'] ?? 0);
            $mapped[] = [
                'label'         => $label . ' ' . $product['name'],
                'subtitle'      => $v['offer_text'] ?? '',
                'base_qty'      => (float)($v['qty'] ?? $v['base_qty'] ?? 1),
                'price'         => $price,
                'regular_price' => (float)($v['regular_price'] ?? ($price > 0 ? round($price * 1.12) : 0)),
                'badge'         => !empty($v['is_default']) ? '⭐ জনপ্রিয় প্যাক' : '',
                'is_default'    => !empty($v['is_default']),
                'inside_fee'    => 40,
                'outside_fee'   => 80,
            ];
        }

        // If product has no defined pack variants, return 1 default variant from base product
        if (empty($mapped)) {
            $mapped[] = [
                'label'         => $product['name'],
                'subtitle'      => $product['selling_unit'] ?: ($product['base_unit'] ?: 'স্ট্যান্ডার্ড প্যাক'),
                'base_qty'      => 1,
                'price'         => (float)($product['sell_price'] ?? 0),
                'regular_price' => (float)($product['regular_price'] ?? 0),
                'badge'         => '⭐ সেরা অফার',
                'is_default'    => true,
                'inside_fee'    => 40,
                'outside_fee'   => 80,
            ];
        }

        echo json_encode([
            'status'   => 'success',
            'product'  => [
                'id'            => (int)$product['id'],
                'name'          => $product['name'],
                'sell_price'    => (float)$product['sell_price'],
                'regular_price' => (float)($product['regular_price'] ?? 0),
                'image_path'    => $product['image_path'] ?? '',
            ],
            'variants' => $mapped,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Admin Live Facebook Pixel & CAPI Health Monitor (with Pagination & Per-Page Limit)
     */
    public function adminPixelLogs()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $lpId      = !empty($_GET['lp_id']) ? (int)$_GET['lp_id'] : null;
        $eventName = !empty($_GET['event']) ? trim((string)$_GET['event']) : null;
        $days      = !empty($_GET['days']) ? max(1, min(90, (int)$_GET['days'])) : 7;

        // Per-page limit selector (15 / 25 / 50 / 100 — defaults to 25 so page stays blazing fast!)
        $allowedLimits = [15, 25, 50, 100];
        $perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
        if (!in_array($perPage, $allowedLimits, true)) {
            $perPage = 25;
        }

        $totalLogs   = $this->model->countPixelLogs($lpId, $eventName, $days);
        $totalPages  = max(1, (int)ceil($totalLogs / $perPage));
        $currentPage = isset($_GET['page']) ? max(1, min($totalPages, (int)$_GET['page'])) : 1;
        $offset      = ($currentPage - 1) * $perPage;

        $pages = $this->model->all();
        $stats = $this->model->getPixelStats($lpId, $days);
        $logs  = $this->model->getRecentPixelLogs($lpId, $eventName, $perPage, $offset, $days);

        $pixelConfig = [
            'enabled'         => FacebookPixelService::isEnabled(),
            'pixel_id'        => FacebookPixelService::getPixelId(),
            'has_capi_token'  => !empty(FacebookPixelService::getCapiToken()),
            'test_event_code' => FacebookPixelService::getTestEventCode(),
        ];

        return View::render('admin/landing_pages/pixel_logs', [
            'title'         => 'ফেসবুক পিক্সেল ও CAPI ট্র্যাকিং মনিটর',
            'pages'         => $pages,
            'stats'         => $stats,
            'logs'          => $logs,
            'selectedLpId'  => $lpId,
            'selectedEvent' => $eventName,
            'days'          => $days,
            'perPage'       => $perPage,
            'currentPage'   => $currentPage,
            'totalPages'    => $totalPages,
            'totalLogs'     => $totalLogs,
            'offset'        => $offset,
            'pixelConfig'   => $pixelConfig,
        ]);
    }

    /**
     * Send a live test event from Admin Pixel Monitor & record result
     */
    public function adminSendTestPixel()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $lpId = !empty($_POST['lp_id']) ? (int)$_POST['lp_id'] : null;
        $eventName = trim($_POST['event_name'] ?? 'ViewContent');
        $allowedEvents = ['PageView', 'ViewContent', 'AddToCart', 'ScrollDepth', 'TimeOnPage', 'CartUpdated', 'InitiateCheckout', 'Purchase'];
        if (!in_array($eventName, $allowedEvents, true)) {
            $eventName = 'ViewContent';
        }

        $page = $lpId ? $this->model->find($lpId) : null;
        $overridePixel = $page['custom_pixel_id'] ?? null;
        $activePixelId = !empty($overridePixel) ? $overridePixel : FacebookPixelService::getPixelId();

        $eventId = 'lp_admin_test_' . strtolower($eventName) . '_' . time();
        $customData = [
            'currency'     => 'BDT',
            'value'        => 950.00,
            'content_name' => $page['title'] ?? 'Landing Page Admin Test',
            'content_type' => 'product',
            'content_ids'  => [$page ? (string)($page['product_id'] ?: $page['id']) : 'test_lp'],
            'num_items'    => 1,
        ];

        $capiRes = FacebookPixelService::sendCapiEvent(
            $eventName,
            $customData,
            ['phone' => '01712345678', 'name' => 'Admin Pixel Test'],
            $eventId,
            null,
            $overridePixel
        );

        $this->model->logPixelEvent([
            'landing_page_id' => $lpId,
            'slug'            => $page['slug'] ?? 'admin-test',
            'event_name'      => $eventName,
            'event_id'        => $eventId,
            'pixel_id'        => $activePixelId,
            'source'          => 'admin_test',
            'capi_status'     => $capiRes['status'] ?? 'error',
            'capi_http_code'  => (int)($capiRes['http_code'] ?? 0),
            'capi_message'    => $capiRes['message'] ?? ($capiRes['status'] === 'success' ? 'Meta CAPI OK' : ''),
            'value_amount'    => 950.00,
            'custom_data'     => $customData,
            'source_url'      => $_SERVER['HTTP_REFERER'] ?? '',
        ]);

        if (($capiRes['status'] ?? '') === 'success') {
            $_SESSION['success'] = "✅ টেস্ট ইভেন্ট ({$eventName}) সফলভাবে Meta CAPI-তে পাঠানো হয়েছে এবং লগ হয়েছে! (HTTP {$capiRes['http_code']})";
        } else {
            $_SESSION['error'] = "⚠️ টেস্ট ইভেন্ট লগ হয়েছে, তবে CAPI স্ট্যাটাস: " . ($capiRes['status'] ?? 'error') . " — " . ($capiRes['message'] ?? 'Pixel ID ও CAPI Token সেটিংস চেক করুন।');
        }

        $q = $lpId ? ('?lp_id=' . $lpId) : '';
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/pixel-logs' . $q);
        exit;
    }

    public function adminClearPixelLogs()
    {
        Middleware::auth(['admin', 'manager']);
        $lpId = !empty($_POST['lp_id']) ? (int)$_POST['lp_id'] : null;
        $this->model->clearPixelLogs($lpId);
        $_SESSION['success'] = 'পিক্সেল ইভেন্ট লগ পরিষ্কার করা হয়েছে।';
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/pixel-logs');
        exit;
    }

    /**
     * Admin Inbox: Customer Re-Order & Callback Requests (from 24h/48h Duplicate Guard)
     */
    public function adminCallbacks()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $lpId = !empty($_GET['lp_id']) ? (int)$_GET['lp_id'] : null;
        $callbacks = $this->model->getCallbackRequests($lpId, 150);
        $pages = $this->model->all();

        return View::render('admin/landing_pages/callbacks', [
            'title'        => 'কলব্যাক ও রি-অর্ডার রিকোয়েস্ট',
            'callbacks'    => $callbacks,
            'pages'        => $pages,
            'selectedLpId' => $lpId,
        ]);
    }

    public function adminCallbackStatus()
    {
        Middleware::auth(['admin', 'manager', 'staff']);
        $id = (int)($_POST['id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? 'called'));
        if ($id > 0) {
            $this->model->updateCallbackStatus($id, $status);
            $_SESSION['success'] = 'কলব্যাক রিকোয়েস্টের স্ট্যাটাস আপডেট হয়েছে।';
        }
        header('Location: ' . $this->baseUrl() . '/admin/landing-pages/callbacks');
        exit;
    }

    // ══════════════════════════════════════════════════════════════════
    // PUBLIC STOREFRONT LANDING PAGE, CHECKOUT, THANK YOU & PIXEL API
    // ══════════════════════════════════════════════════════════════════

    public function show()
    {
        $slug = trim((string)($_GET['slug'] ?? ''));
        if ($slug === '') {
            http_response_code(404);
            return View::render('errors/404');
        }

        $isAdminPreview = !empty($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'manager', 'staff'], true);
        $page = null;

        if ($isAdminPreview) {
            $page = $this->model->findBySlug($slug, false);
        } else {
            $page = Cache::remember('slug_' . $slug, 120, function () use ($slug) {
                return $this->model->findBySlug($slug, true);
            }, 'landing_pages');
        }

        if (!$page) {
            http_response_code(404);
            return View::render('errors/404');
        }

        // Count unique session view (throttled so refreshes don't spam DB writes)
        $viewedKey = 'lp_viewed_' . $page['id'];
        if (empty($_SESSION[$viewedKey]) && !$isAdminPreview) {
            $_SESSION[$viewedKey] = time();
            $this->model->incrementViews((int)$page['id']);
        }

        // Store branding (logo & store name)
        $siteName = 'Sohoz Sodai';
        $siteLogo = '';
        try {
            $siteName = \Models\Setting::get('store_name') ?: \Models\Setting::get('site_name') ?: 'Sohoz Sodai';
            $siteLogo = \Models\Setting::get('site_logo') ?: '';
        } catch (\Throwable $e) {
        }

        // Effective Pixel ID (Landing page override OR global setting)
        $activePixelId = !empty($page['custom_pixel_id']) ? $page['custom_pixel_id'] : FacebookPixelService::getPixelId();
        $pixelEnabled  = !empty($activePixelId) && (FacebookPixelService::isEnabled() || !empty($page['custom_pixel_id']));

        return View::render('landing/show', [
            'page'          => $page,
            'siteName'      => $siteName,
            'siteLogo'      => $siteLogo,
            'activePixelId' => $activePixelId,
            'pixelEnabled'  => $pixelEnabled,
            'isAdminPreview'=> $isAdminPreview,
            'base'          => $this->baseUrl(),
        ]);
    }

    /**
     * Public Guest One-Page Checkout Submission (NO Login Required!)
     */
    public function placeOrder()
    {
        $lpId = (int)($_POST['landing_page_id'] ?? 0);
        $page = $this->model->find($lpId);

        if (!$page) {
            $_SESSION['lp_error'] = 'দুঃখিত, এই অফার পেজটি বর্তমানে পাওয়া যাচ্ছে না।';
            header('Location: ' . $this->baseUrl() . '/');
            exit;
        }

        $redirectBack = $this->baseUrl() . '/lp/' . rawurlencode($page['slug']) . '#order-section';

        $name    = trim((string)($_POST['customer_name'] ?? ''));
        $phone   = trim((string)($_POST['customer_phone'] ?? ''));
        $address = trim((string)($_POST['customer_address'] ?? ''));
        $note    = trim((string)($_POST['order_note'] ?? ''));
        $zone    = ($_POST['delivery_zone'] ?? 'zone1') === 'zone2' ? 'zone2' : 'zone1';

        if ($name === '' || mb_strlen($name) < 2) {
            $_SESSION['lp_error'] = 'অনুগ্রহ করে আপনার সম্পূর্ণ নাম লিখুন।';
            header('Location: ' . $redirectBack);
            exit;
        }

        $cleanPhone = str_replace(['০','১','২','৩','৪','৫','৬','৭','৮','৯'], ['0','1','2','3','4','5','6','7','8','9'], $phone);
        $cleanPhone = preg_replace('/[^0-9]/', '', $cleanPhone);
        if (str_starts_with($cleanPhone, '8801') && strlen($cleanPhone) === 13) {
            $corePhone = substr($cleanPhone, 2);
        } elseif (str_starts_with($cleanPhone, '01') && strlen($cleanPhone) === 11) {
            $corePhone = $cleanPhone;
        } else {
            $_SESSION['lp_error'] = 'অনুগ্রহ করে সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।';
            header('Location: ' . $redirectBack);
            exit;
        }

        // 24h / 48h Duplicate Order Guard for the SAME product / landing page
        $blockHours = isset($page['duplicate_block_hours']) ? (int)$page['duplicate_block_hours'] : 48;
        if ($blockHours > 0) {
            $existingRecent = $this->model->findRecentOrderForProduct(
                $corePhone,
                (int)$page['id'],
                !empty($page['product_id']) ? (int)$page['product_id'] : null,
                (string)$page['slug'],
                $blockHours
            );
            if ($existingRecent) {
                $_SESSION['lp_duplicate_block'] = [
                    'landing_page_id' => (int)$page['id'],
                    'slug'            => $page['slug'],
                    'order_id'        => (int)$existingRecent['id'],
                    'ordered_at'      => $existingRecent['created_at'],
                    'hours'           => $blockHours,
                    'customer_name'   => $name,
                    'customer_phone'  => $corePhone,
                    'customer_address'=> $address,
                ];
                header('Location: ' . $this->baseUrl() . '/lp/' . rawurlencode($page['slug']) . '#duplicate-callback-box');
                exit;
            }
        }

        if ($address === '' || mb_strlen($address) < 5) {
            $_SESSION['lp_error'] = 'অনুগ্রহ করে আপনার সম্পূর্ণ ডেলিভারি ঠিকানা লিখুন।';
            header('Location: ' . $redirectBack);
            exit;
        }

        // Authoritative server-side parsing of selected variants
        $variants = $page['variants'] ?? [];
        $selectedVariantsRaw = $_POST['selected_variants'] ?? []; // array of variant indices
        $variantQtysRaw      = $_POST['variant_qty'] ?? [];

        if (!is_array($selectedVariantsRaw)) {
            $selectedVariantsRaw = [$selectedVariantsRaw];
        }
        $selectedIndices = [];
        foreach ($selectedVariantsRaw as $idx) {
            $idxInt = (int)$idx;
            if (isset($variants[$idxInt]) && !in_array($idxInt, $selectedIndices, true)) {
                $selectedIndices[] = $idxInt;
            }
        }
        // In single mode, enforce 1 variant
        if (($page['selection_mode'] ?? 'single') === 'single' && count($selectedIndices) > 1) {
            $selectedIndices = [$selectedIndices[0]];
        }
        if (empty($selectedIndices) && !empty($variants)) {
            $_SESSION['lp_error'] = 'অনুগ্রহ করে অন্তত একটি প্যাকেজ বা ভেরিয়েন্ট সিলেক্ট করুন।';
            header('Location: ' . $redirectBack);
            exit;
        }

        // Calculate authoritative subtotal & dynamic delivery fee
        $orderLines = [];
        $subtotal = 0.0;
        $deliveryFees = [];
        $mainProductId = !empty($page['product_id']) ? (int)$page['product_id'] : null;

        // Fallback product_id if landing page wasn't linked to a product (get first active product to satisfy FK if any)
        if (!$mainProductId) {
            $fallbackProd = $this->db->query("SELECT id FROM products ORDER BY id ASC LIMIT 1")->fetch();
            $mainProductId = $fallbackProd ? (int)$fallbackProd['id'] : null;
        }

        foreach ($selectedIndices as $vIdx) {
            $v = $variants[$vIdx];
            $qty = max(1, min(50, (int)($variantQtysRaw[$vIdx] ?? 1)));
            $unitPrice = (float)($v['price'] ?? 0);
            $lineTotal = $unitPrice * $qty;
            $subtotal += $lineTotal;

            $feeForZone = ($zone === 'zone1')
                ? (float)($v['inside_fee'] ?? $page['zone1_default_fee'] ?? 0)
                : (float)($v['outside_fee'] ?? $page['zone2_default_fee'] ?? 0);
            $deliveryFees[] = $feeForZone;

            $orderLines[] = [
                'product_id' => $mainProductId,
                'unit_title' => $v['label'],
                'base_qty'   => (float)($v['base_qty'] ?? 1),
                'quantity'   => $qty,
                'price'      => $unitPrice,
                'is_addon'   => false,
            ];
        }

        // Cross-sell / extra add-on items
        $crossSells = $page['cross_sells'] ?? [];
        $selectedAddonsRaw = $_POST['selected_addons'] ?? [];
        if (is_array($selectedAddonsRaw)) {
            foreach ($selectedAddonsRaw as $aIdx) {
                $aIdxInt = (int)$aIdx;
                if (!isset($crossSells[$aIdxInt])) {
                    continue;
                }
                $addon = $crossSells[$aIdxInt];
                $addonPrice = (float)($addon['price'] ?? 0);
                $subtotal += $addonPrice;
                $orderLines[] = [
                    'product_id' => !empty($addon['product_id']) ? (int)$addon['product_id'] : $mainProductId,
                    'unit_title' => '[অ্যাড-অন] ' . $addon['name'],
                    'base_qty'   => 1.0,
                    'quantity'   => 1,
                    'price'      => $addonPrice,
                    'is_addon'   => true,
                ];
            }
        }

        // If any selected package unlocks Free Delivery (min fee = 0), customer gets the best delivery rate (min of selected packages)
        $deliveryCharge = !empty($deliveryFees)
            ? min($deliveryFees)
            : (float)($zone === 'zone1' ? ($page['zone1_default_fee'] ?? 40) : ($page['zone2_default_fee'] ?? 80));

        $totalAmount = round($subtotal + $deliveryCharge, 2);
        $zoneLabel   = ($zone === 'zone1') ? ($page['zone1_name'] ?? 'সদরের মধ্যে') : ($page['zone2_name'] ?? 'সদরের বাহিরে');

        try {
            // Instantiate Customer model BEFORE transaction so any first-time schema check never implicitly commits PDO transaction
            $customerModel = new \Models\Customer();
            $pdo = $this->db->getConnection();
            $pdo->beginTransaction();

            // 1. Find or create guest customer by phone (NO login required!)
            $customer = $customerModel->findByPhone($corePhone);
            if ($customer) {
                $customerId = (int)$customer['id'];
                $this->db->query(
                    "UPDATE customers SET address_details = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                    [$address, $name, $customerId]
                );
            } else {
                $dummyPass = password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT);
                $savedPhone = \Models\Customer::formatWithCountryCode($corePhone) ?? ('+88' . $corePhone);
                $uniqueCode = 'CUST' . time() . rand(10, 99);
                $this->db->query(
                    "INSERT INTO customers (unique_code, name, phone, address_details, password, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                    [$uniqueCode, $name, $savedPhone, $address, $dummyPass]
                );
                $customerId = (int)$pdo->lastInsertId();
            }

            // 2. Insert real Order so it flows into Admin Orders, POS, Packaging, Invoice, Delivery Rider
            $riderNote = "🎯 FB ল্যান্ডিং পেজ (/lp/{$page['slug']}) | এলাকা: {$zoneLabel}" . ($note !== '' ? " | নোট: {$note}" : '');
            $adminNote = "🎯 Landing Page: {$page['title']} ({$zoneLabel})" . ($deliveryCharge == 0 ? " [ফ্রি ডেলিভারি]" : "");

            $this->db->query(
                "INSERT INTO orders (customer_id, area_id, zone_id, point_id, status, total_amount, original_amount, delivery_charge, delivery_discount, amount_changed_by, amount_change_reason, payment_method, rider_note, admin_note, delivery_address, contact_number)
                 VALUES (?, NULL, NULL, NULL, 'pending', ?, ?, ?, 0, 'system', 'FB Landing Page Order', 'cash', ?, ?, ?, ?)",
                [$customerId, $totalAmount, $totalAmount, $deliveryCharge, $riderNote, $adminNote, $address, $corePhone]
            );
            $orderId = (int)$pdo->lastInsertId();

            // 3. Insert Order Items & deduct stock
            $stmtItem  = $pdo->prepare("INSERT INTO order_items (order_id, product_id, unit_title, base_qty, quantity, price) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");

            $pixelContents = [];
            $contentIds = [];
            $totalNumItems = 0;

            foreach ($orderLines as $line) {
                $pid = $line['product_id'];
                $stmtItem->execute([
                    $orderId,
                    $pid,
                    $line['unit_title'],
                    $line['base_qty'],
                    $line['quantity'],
                    $line['price'],
                ]);
                if ($pid) {
                    $stmtStock->execute([$line['quantity'] * $line['base_qty'], $pid]);
                    $contentIds[] = (string)$pid;
                }
                $totalNumItems += (int)$line['quantity'];
                $pixelContents[] = [
                    'id'         => (string)($pid ?: ('lp_' . $page['id'])),
                    'quantity'   => (int)$line['quantity'],
                    'item_price' => (float)$line['price'],
                ];
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            // Increment landing page order count
            $this->model->incrementOrders((int)$page['id']);

            // Set per-landing-page order cookie for 24h/48h duplicate guard UI on this device
            $blockHours = isset($page['duplicate_block_hours']) ? (int)$page['duplicate_block_hours'] : 48;
            if ($blockHours > 0 && !headers_sent()) {
                $cookieName = 'lp_ord_' . (int)$page['id'];
                $cookieVal  = json_encode([
                    'order_id'   => $orderId,
                    'ordered_at' => date('Y-m-d H:i:s'),
                    'phone'      => $corePhone,
                    'name'       => $name,
                ], JSON_UNESCAPED_UNICODE);
                setcookie($cookieName, $cookieVal, [
                    'expires'  => time() + ($blockHours * 3600),
                    'path'     => '/',
                    'secure'   => \Core\Auth::isSecureRequest(),
                    'httponly' => false,
                    'samesite' => 'Lax',
                ]);
            }

            // Send push notification if available
            try {
                if (class_exists('\Models\PushNotification')) {
                    $pushModel = new \Models\PushNotification();
                    $pushModel->sendOrderStatusNotification($orderId, 'pending', 'ল্যান্ডিং পেজ থেকে আপনার অর্ডারটি সফলভাবে গৃহীত হয়েছে।');
                }
            } catch (\Throwable $ex) {
            }

            // 4. Fire Server-Side Meta Conversions API (CAPI) Purchase Event with Deterministic Event ID for Browser Deduplication
            $purchaseEventId = 'lp_purchase_' . $orderId;
            $overridePixel   = !empty($page['custom_pixel_id']) ? $page['custom_pixel_id'] : null;
            $activePixelId   = $overridePixel ?: FacebookPixelService::getPixelId();

            $purchaseCustomData = [
                'currency'     => 'BDT',
                'value'        => (float)$totalAmount,
                'order_id'     => (string)$orderId,
                'content_name' => $page['title'],
                'content_type' => 'product',
                'content_ids'  => array_values(array_unique($contentIds ?: [(string)$page['id']])),
                'contents'     => $pixelContents,
                'num_items'    => $totalNumItems,
            ];

            $capiResult = ['status' => 'skipped', 'http_code' => 0, 'message' => 'Pixel not enabled'];
            try {
                if (!empty($activePixelId)) {
                    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $sourceUrl = "{$protocol}://{$host}" . $this->baseUrl() . '/lp/' . $page['slug'];

                    $capiResult = FacebookPixelService::sendCapiEvent(
                        'Purchase',
                        $purchaseCustomData,
                        [
                            'phone'   => $corePhone,
                            'name'    => $name,
                            'address' => $address,
                        ],
                        $purchaseEventId,
                        $sourceUrl,
                        $overridePixel
                    );
                }
            } catch (\Throwable $fbEx) {
                $capiResult = ['status' => 'error', 'http_code' => 0, 'message' => $fbEx->getMessage()];
            }

            // Log Server Purchase event in Admin Pixel Monitor
            $this->model->logPixelEvent([
                'landing_page_id' => (int)$page['id'],
                'slug'            => $page['slug'],
                'event_name'      => 'Purchase',
                'event_id'        => $purchaseEventId,
                'pixel_id'        => $activePixelId,
                'source'          => 'server_capi',
                'capi_status'     => $capiResult['status'] ?? 'skipped',
                'capi_http_code'  => (int)($capiResult['http_code'] ?? 0),
                'capi_message'    => $capiResult['message'] ?? (($capiResult['status'] ?? '') === 'success' ? 'Meta CAPI OK' : ''),
                'value_amount'    => (float)$totalAmount,
                'order_id'        => $orderId,
                'custom_data'     => $purchaseCustomData,
                'source_url'      => $this->baseUrl() . '/lp/' . $page['slug'],
            ]);

            // Save order metadata in session as extra fallback for Thank You page
            $_SESSION['lp_last_order'] = [
                'order_id'        => $orderId,
                'landing_page_id' => (int)$page['id'],
                'event_id'        => $purchaseEventId,
                'customer_name'   => $name,
                'customer_phone'  => $corePhone,
                'delivery_zone'   => $zoneLabel,
                'pixel_data'      => $purchaseCustomData,
            ];

            $token = $this->makeOrderToken($orderId, (int)$page['id']);
            header('Location: ' . $this->baseUrl() . "/lp/thank-you?order_id={$orderId}&lp={$page['id']}&token={$token}");
            exit;
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('LandingPageController::placeOrder error: ' . $e->getMessage());
            $_SESSION['lp_error'] = 'অর্ডার প্রসেস করতে সমস্যা হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।';
            header('Location: ' . $redirectBack);
            exit;
        }
    }

    /**
     * Public Callback / Re-Order Query Submission (when 24h/48h duplicate guard triggers)
     */
    public function submitCallback()
    {
        $lpId = (int)($_POST['landing_page_id'] ?? 0);
        $page = $lpId > 0 ? $this->model->find($lpId) : null;
        $slug = $page ? $page['slug'] : trim((string)($_POST['slug'] ?? ''));
        $redirectBack = $this->baseUrl() . ($slug !== '' ? ('/lp/' . rawurlencode($slug) . '#duplicate-callback-box') : '/');

        $name    = trim((string)($_POST['customer_name'] ?? ''));
        $phone   = trim((string)($_POST['customer_phone'] ?? ''));
        $address = trim((string)($_POST['customer_address'] ?? ''));
        $note    = trim((string)($_POST['query_note'] ?? ''));
        $existingOrderId = !empty($_POST['existing_order_id']) ? (int)$_POST['existing_order_id'] : null;

        $normPhone = str_replace(['০','১','২','৩','৪','৫','৬','৭','৮','৯'], ['0','1','2','3','4','5','6','7','8','9'], $phone);
        $digits = preg_replace('/[^0-9]/', '', $normPhone);
        if ($name === '' || strlen($digits) < 10) {
            $_SESSION['lp_callback_error'] = 'অনুগ্রহ করে আপনার নাম ও সঠিক মোবাইল নম্বর দিন।';
            header('Location: ' . $redirectBack);
            exit;
        }

        $this->model->createCallbackRequest([
            'landing_page_id'   => $lpId ?: null,
            'slug'              => $slug,
            'existing_order_id' => $existingOrderId,
            'customer_name'     => $name,
            'customer_phone'    => $digits,
            'customer_address'  => $address,
            'query_note'        => $note !== '' ? $note : 'রি-অর্ডার বা অর্ডার সংক্রান্ত কলব্যাক রিকোয়েস্ট',
        ]);

        $_SESSION['lp_callback_success'] = 'ধন্যবাদ! আপনার তথ্য সফলভাবে আমাদের টিমের কাছে পৌঁছে গেছে। খুব শীঘ্রই আমাদের প্রতিনিধি আপনাকে কল করে কথা বলবেন।';
        header('Location: ' . $redirectBack);
        exit;
    }

    /**
     * Dedicated Thank You Page with Deduplicated Browser Meta Pixel Purchase Event
     */
    public function thankYou()
    {
        $orderId = (int)($_GET['order_id'] ?? 0);
        $lpId    = (int)($_GET['lp'] ?? 0);
        $token   = trim((string)($_GET['token'] ?? ''));

        $sessionFallback = $_SESSION['lp_last_order'] ?? null;
        $isValidToken = ($orderId > 0 && $lpId > 0 && hash_equals($this->makeOrderToken($orderId, $lpId), $token));
        $isValidSession = ($sessionFallback && (int)$sessionFallback['order_id'] === $orderId);

        if (!$isValidToken && !$isValidSession) {
            header('Location: ' . $this->baseUrl() . '/');
            exit;
        }

        $order = $this->db->query("
            SELECT o.*, c.name AS customer_name, c.phone AS customer_phone
            FROM orders o
            LEFT JOIN customers c ON c.id = o.customer_id
            WHERE o.id = ? LIMIT 1
        ", [$orderId])->fetch();

        if (!$order) {
            header('Location: ' . $this->baseUrl() . '/');
            exit;
        }

        $items = $this->db->query("
            SELECT oi.*, p.name AS product_name, p.image_path
            FROM order_items oi
            LEFT JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id = ?
        ", [$orderId])->fetchAll();

        $page = $lpId > 0 ? $this->model->find($lpId) : null;

        $activePixelId = !empty($page['custom_pixel_id']) ? $page['custom_pixel_id'] : FacebookPixelService::getPixelId();
        $pixelEnabled  = !empty($activePixelId) && (FacebookPixelService::isEnabled() || !empty($page['custom_pixel_id']));

        // Deterministic eventID matches Server CAPI Purchase event ('lp_purchase_' . $orderId)
        $purchaseEventId = 'lp_purchase_' . $orderId;

        $contentIds = [];
        $contents   = [];
        $numItems   = 0;
        foreach ($items as $it) {
            $cid = (string)($it['product_id'] ?: ($page['id'] ?? $orderId));
            $contentIds[] = $cid;
            $qty = max(1, (int)$it['quantity']);
            $numItems += $qty;
            $contents[] = [
                'id'         => $cid,
                'quantity'   => $qty,
                'item_price' => (float)$it['price'],
            ];
        }

        $purchasePayload = [
            'currency'     => 'BDT',
            'value'        => (float)$order['total_amount'],
            'order_id'     => (string)$orderId,
            'content_name' => $page['title'] ?? ("Order #{$orderId}"),
            'content_type' => 'product',
            'content_ids'  => array_values(array_unique($contentIds ?: [(string)$orderId])),
            'contents'     => $contents,
            'num_items'    => $numItems,
        ];

        $siteName = 'Sohoz Sodai';
        $siteLogo = '';
        try {
            $siteName = \Models\Setting::get('store_name') ?: \Models\Setting::get('site_name') ?: 'Sohoz Sodai';
            $siteLogo = \Models\Setting::get('site_logo') ?: '';
        } catch (\Throwable $e) {
        }

        return View::render('landing/thank_you', [
            'order'           => $order,
            'items'           => $items,
            'page'            => $page,
            'siteName'        => $siteName,
            'siteLogo'        => $siteLogo,
            'activePixelId'   => $activePixelId,
            'pixelEnabled'    => $pixelEnabled,
            'purchaseEventId' => $purchaseEventId,
            'purchasePayload' => $purchasePayload,
            'base'            => $this->baseUrl(),
        ]);
    }

    /**
     * Public Beacon API: Receives Landing Page Pixel Events -> Sends Meta CAPI (deduplicated) + Logs for Admin Monitor
     */
    public function apiTrackPixel()
    {
        header('Content-Type: application/json; charset=utf-8');

        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) {
            $data = $_POST;
        }

        $eventName = trim((string)($data['event_name'] ?? ''));
        $allowedEvents = [
            'PageView',
            'ViewContent',
            'AddToCart',
            'ScrollDepth',
            'TimeOnPage',
            'CartUpdated',
            'InitiateCheckout',
            'Purchase',
        ];
        if (!in_array($eventName, $allowedEvents, true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Unsupported event']);
            exit;
        }

        $lpId        = !empty($data['landing_page_id']) ? (int)$data['landing_page_id'] : null;
        $slug        = substr(trim((string)($data['slug'] ?? '')), 0, 160);
        $eventId     = substr(trim((string)($data['event_id'] ?? '')), 0, 120);
        $sourceUrl   = substr(trim((string)($data['source_url'] ?? ($_SERVER['HTTP_REFERER'] ?? ''))), 0, 500);
        $customData  = is_array($data['custom_data'] ?? null) ? $data['custom_data'] : [];
        $orderId     = !empty($data['order_id']) ? (int)$data['order_id'] : null;
        $browserOnly = !empty($data['browser_only']); // e.g., Thank You page confirms browser Purchase fired (CAPI already sent in placeOrder)

        $overridePixel = null;
        if ($lpId) {
            $lp = $this->model->find($lpId);
            if ($lp && !empty($lp['custom_pixel_id'])) {
                $overridePixel = $lp['custom_pixel_id'];
            }
            if ($lp && $slug === '') {
                $slug = $lp['slug'];
            }
        }
        $activePixelId = $overridePixel ?: FacebookPixelService::getPixelId();

        $capiRes = ['status' => 'skipped', 'http_code' => 0, 'message' => 'Browser logged'];
        $sourceType = $browserOnly ? 'browser_verified' : 'browser+capi';

        if (!$browserOnly && !empty($activePixelId)) {
            $capiRes = FacebookPixelService::sendCapiEvent(
                $eventName,
                $customData,
                [],
                $eventId ?: null,
                $sourceUrl ?: null,
                $overridePixel
            );
        }

        $this->model->logPixelEvent([
            'landing_page_id' => $lpId,
            'slug'            => $slug,
            'event_name'      => $eventName,
            'event_id'        => $eventId,
            'pixel_id'        => $activePixelId,
            'source'          => $sourceType,
            'capi_status'     => $browserOnly ? 'success' : ($capiRes['status'] ?? 'skipped'),
            'capi_http_code'  => $browserOnly ? 200 : (int)($capiRes['http_code'] ?? 0),
            'capi_message'    => $browserOnly ? 'Browser Purchase Fired (Deduplicated with Server CAPI)' : ($capiRes['message'] ?? (($capiRes['status'] ?? '') === 'success' ? 'Meta CAPI OK' : '')),
            'value_amount'    => isset($customData['value']) ? (float)$customData['value'] : 0.00,
            'order_id'        => $orderId,
            'custom_data'     => $customData,
            'source_url'      => $sourceUrl,
        ]);

        echo json_encode([
            'status'      => 'ok',
            'event_name'  => $eventName,
            'event_id'    => $eventId,
            'capi_status' => $capiRes['status'] ?? 'skipped',
        ]);
        exit;
    }
}
