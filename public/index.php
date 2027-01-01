<?php

// Enable Gzip output compression if supported by client & not already enabled by server
if (!ob_get_level()) {
    if (!ini_get('zlib.output_compression') && isset($_SERVER['HTTP_ACCEPT_ENCODING']) && stripos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false && function_exists('ob_gzhandler')) {
        ob_start('ob_gzhandler');
    } else {
        ob_start();
    }
}

// ── Security Bootstrap: Force HTTPS (301 on live), Security Headers & Error Hiding ──
require_once __DIR__ . '/../src/Core/Security.php';
\Core\Security::enforceHttps();
\Core\Security::sendSecurityHeaders();
if (!\Core\Security::isLocalHost()) {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('expose_php', '0');
}

// ── Persistent Session Settings: Keep user logged in persistently (1 year lifetime) ──
$sessionLifetime = 365 * 24 * 60 * 60; // 1 year (31,536,000 seconds)
ini_set('session.gc_maxlifetime', (string)$sessionLifetime);
ini_set('session.cookie_lifetime', (string)$sessionLifetime);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');

// Isolated session storage so other scripts/sites on XAMPP do not garbage-collect our sessions
$sessionSavePath = dirname(__DIR__) . '/storage/sessions';
if (!is_dir($sessionSavePath)) {
    @mkdir($sessionSavePath, 0750, true);
}
if (is_dir($sessionSavePath) && is_writable($sessionSavePath)) {
    ini_set('session.save_path', $sessionSavePath);
}

if (session_status() === PHP_SESSION_NONE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
        || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}


// Autoloader (Manual implementation since we might not have Composer autoloader set up for custom namespace yet, standard PSR-4 is better)
spl_autoload_register(function ($class) {
    $base_dir = __DIR__ . '/../src/';
    $file = $base_dir . str_replace('\\', '/', $class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// Load global helpers
require_once __DIR__ . '/../src/helpers.php';

use Core\Router;
use Core\Database;
use Core\Lang;
use Core\Tracker;
use Core\Auth;

// Load Config
$config = require __DIR__ . '/../config/database.php';

// Initialize Database (Global helper or Dependency Injection)
// For simplicity in raw PHP, we might store it in a static registry or global variable
$db = new Database($config);

// Restore persistent login from secure cookies if session was cleared or browser reopened
Auth::restoreSessionFromCookie($db);

// Ensure CSRF token is available in active session
\Core\CSRF::token();

// Initialize Language
Lang::init();

// Track Public Page Visitors & Activities
Tracker::trackPageView();

// Initialize Router
$router = new Router();

// Define Routes
$router->get('/', 'ShopController@index');
$router->get('/shop', 'ShopController@shop');
$router->get('/category', 'ShopController@category');
$router->get('/product', 'ShopController@product');
$router->get('/cart', 'ShopController@cart');
$router->get('/cart/data', 'ShopController@cartData');
$router->post('/cart/add', 'ShopController@addToCart');
$router->post('/cart/remove', 'ShopController@removeFromCart');
$router->post('/cart/update', 'ShopController@updateCart');
$router->get('/checkout', 'ShopController@checkout');
$router->post('/checkout/place-order', 'ShopController@placeOrder');
$router->post('/checkout/fast-order', 'ShopController@fastOrder');
$router->post('/api/fast-order', 'ShopController@fastOrder');
$router->get('/order/success', 'ShopController@success');
$router->get('/set-language', 'ShopController@setLanguage');
$router->post('/set-language', 'ShopController@setLanguage');

// API Routes for search & cascading dropdowns
$router->get('/api/search', 'ShopController@apiSearch');
$router->get('/api/zones', 'ShopController@getZones');
$router->get('/api/points', 'ShopController@getPoints');
$router->post('/api/apply-coupon', 'ShopController@applyCoupon');
$router->post('/api/meta-capi', 'ShopController@apiMetaCapi');

// Customer Auth Routes
$router->get('/checkout/auth', 'CustomerAuthController@showAuth');
$router->get('/customer/login', 'CustomerAuthController@showAuth');
$router->get('/customer/register', 'CustomerAuthController@showAuth');
$router->get('/register', 'CustomerAuthController@showAuth');
$router->post('/checkout/login', 'CustomerAuthController@login');
$router->post('/checkout/signup', 'CustomerAuthController@signup');
$router->post('/checkout/check-phone', 'CustomerAuthController@checkPhone');
$router->post('/checkout/send-signup-otp', 'CustomerAuthController@sendSignupOtp');
$router->post('/checkout/verify-signup-otp', 'CustomerAuthController@verifySignupOtp');
$router->post('/checkout/resend-signup-otp', 'CustomerAuthController@resendSignupOtp');
$router->get('/checkout/forgot-password', 'CustomerAuthController@showForgotPassword');
$router->get('/customer/forgot-password', 'CustomerAuthController@showForgotPassword');
$router->post('/checkout/forgot-password/send-otp', 'CustomerAuthController@sendForgotPasswordOtp');
$router->post('/checkout/forgot-password/reset', 'CustomerAuthController@resetPassword');
$router->get('/checkout/reset-password', 'CustomerAuthController@showForgotPassword');
$router->post('/checkout/reset-password', 'CustomerAuthController@resetPassword');
$router->post('/checkout/firebase-login', 'CustomerAuthController@firebaseLogin');
$router->post('/checkout/firebase-verify-signup', 'FirebaseAuthController@verifySignup');
$router->post('/checkout/firebase-verify-login', 'FirebaseAuthController@verifyLogin');
$router->get('/customer/logout', 'CustomerAuthController@logout');

// OTP Routes
$router->get('/checkout/otp-verify', 'CustomerAuthController@showOtpVerify');
$router->post('/checkout/otp-verify', 'CustomerAuthController@verifyOtp');
$router->post('/checkout/otp-resend', 'CustomerAuthController@resendOtp');
$router->post('/account/initiate-password-otp', 'CustomerAuthController@initiatePasswordChangeOtp');

// Customer Account / Dashboard Routes
$router->get('/account', 'CustomerDashboardController@dashboard');
$router->get('/account/orders', 'CustomerDashboardController@orders');
$router->get('/account/order-detail', 'CustomerDashboardController@orderDetail');
$router->get('/account/profile', 'CustomerDashboardController@profile');
$router->post('/account/profile/update', 'CustomerDashboardController@updateProfile');
$router->get('/account/change-password', 'CustomerDashboardController@changePassword');
$router->post('/account/change-password', 'CustomerDashboardController@updatePassword');

// Customer Account - Embedded Field Agent Routes
$router->get('/account/agent/dashboard', 'CustomerDashboardController@agentDashboard');
$router->get('/account/agent/shop', 'CustomerDashboardController@agentShop');
$router->get('/account/agent/checkout', 'CustomerDashboardController@agentCheckout');
$router->get('/account/agent/orders', 'CustomerDashboardController@agentOrders');
$router->get('/account/agent/order-detail', 'CustomerDashboardController@agentOrderDetail');
$router->get('/account/agent/customers', 'CustomerDashboardController@agentCustomers');

$router->get('/login', 'AuthController@showLogin');
$router->post('/login', 'AuthController@login');
$router->get('/logout', 'AuthController@logout');

// Admin Routes
$router->get('/admin/dashboard', 'AdminController@dashboard');
$router->get('/admin/profile', 'ProfileController@index');
$router->post('/admin/profile/update', 'ProfileController@update');

// Warehouse Routes
$router->get('/admin/warehouses', 'WarehouseController@index');
$router->post('/admin/warehouses/store', 'WarehouseController@store');
$router->post('/admin/warehouses/delete', 'WarehouseController@destroy');

// Area Routes
$router->get('/admin/areas', 'AreaController@index');
$router->post('/admin/areas/store', 'AreaController@store');
$router->post('/admin/areas/delete', 'AreaController@destroy');

// Vendor Routes
$router->get('/admin/vendors', 'VendorController@index');
$router->post('/admin/vendors/store', 'VendorController@store');
$router->post('/admin/vendors/delete', 'VendorController@destroy');

// Product Routes
$router->get('/admin/products/dashboard', 'ProductController@dashboard');
$router->get('/admin/products', 'ProductController@index');
$router->post('/admin/products/store', 'ProductController@store');
$router->post('/admin/products/delete', 'ProductController@destroy');
$router->post('/admin/products/restore', 'ProductController@restore');
$router->post('/admin/products/duplicate', 'ProductController@duplicate');
$router->get('/admin/products/get', 'ProductController@getJson');
$router->get('/admin/products/edit', 'ProductController@edit');
$router->post('/admin/products/update', 'ProductController@update');
$router->get('/admin/products/bulk-import', 'ProductController@bulkImportIndex');
$router->get('/admin/products/bulk-demo', 'ProductController@bulkImportDemo');
$router->post('/admin/products/bulk-chunk-import', 'ProductController@bulkChunkImport');
$router->post('/admin/products/bulk-preview', 'ProductController@bulkImportPreview');
$router->post('/admin/products/bulk-store', 'ProductController@bulkImportStore');
$router->post('/admin/products/bulk-store-manual', 'ProductController@bulkStoreManual');
$router->get('/admin/products/verification', 'ProductController@verificationIndex');
$router->post('/admin/products/verification-update', 'ProductController@verificationUpdate');
$router->get('/admin/products/on-demand', 'ProductController@onDemandIndex');
$router->get('/admin/products/availability', 'ProductController@availabilityIndex');
$router->post('/admin/products/availability-update', 'ProductController@availabilityUpdate');
$router->post('/admin/products/bulk-status-update', 'ProductController@bulkStatusUpdate');
$router->get('/admin/products/procurement', 'ProductController@procurementIndex');
$router->get('/admin/products/image-finder', 'ProductController@imageFinderIndex');
$router->get('/admin/products/search-web-images', 'ProductController@searchWebImages');
$router->post('/admin/products/save-web-image', 'ProductController@saveWebImage');
$router->post('/admin/products/auto-match-single', 'ProductController@autoMatchSingle');
$router->get('/admin/products/shwapno-importer', 'ProductController@shwapnoImporterIndex');
$router->get('/admin/products/shwapno-category-fetch', 'ProductController@shwapnoCategoryFetch');
$router->post('/admin/products/shwapno-import-single', 'ProductController@shwapnoImportSingle');
$router->post('/admin/products/shwapno-setup-category', 'ProductController@shwapnoSetupCategory');
$router->post('/admin/products/shwapno-setup-all-categories', 'ProductController@shwapnoSetupAllCategories');




// Category Routes
$router->get('/admin/categories', 'CategoryController@index');
$router->post('/admin/categories/store', 'CategoryController@store');
$router->post('/admin/categories/delete', 'CategoryController@destroy');
$router->get('/admin/categories/edit', 'CategoryController@edit');
$router->post('/admin/categories/update', 'CategoryController@update');
$router->get('/admin/categories/fetch-image', 'CategoryController@fetchImageCandidates');
$router->post('/admin/categories/auto-image', 'CategoryController@autoImage');

// Brand Routes
$router->get('/admin/brands', 'BrandController@index');
$router->post('/admin/brands/store', 'BrandController@store');
$router->post('/admin/brands/delete', 'BrandController@destroy');
$router->get('/admin/brands/edit', 'BrandController@edit');
$router->post('/admin/brands/update', 'BrandController@update');

// Area Routes
$router->get('/admin/areas', 'AreaController@index');
$router->post('/admin/areas/store', 'AreaController@store');
$router->post('/admin/areas/delete', 'AreaController@destroy');
$router->get('/admin/areas/edit', 'AreaController@edit');
$router->post('/admin/areas/update', 'AreaController@update');

// Zones
$router->get('/admin/zones', 'ZoneController@index');
$router->post('/admin/zones/store', 'ZoneController@store');
$router->get('/admin/zones/edit', 'ZoneController@edit');
$router->post('/admin/zones/update', 'ZoneController@update');
$router->post('/admin/zones/delete', 'ZoneController@destroy');
$router->post('/admin/zones/bulk-delete', 'ZoneController@bulkDestroy');
$router->post('/admin/zones/clean-corrupted', 'ZoneController@cleanCorrupted');

// Vendors
$router->get('/admin/customers/search-api', 'CustomerController@apiSearch');
$router->get('/admin/vendors', 'VendorController@index');
$router->post('/admin/vendors/store', 'VendorController@store');
$router->post('/admin/vendors/delete', 'VendorController@destroy');
$router->get('/admin/vendors/ledger', 'VendorController@ledger');
$router->post('/admin/vendors/payment', 'VendorController@payment');

// Purchases
$router->get('/admin/purchases', 'PurchaseController@index');
$router->get('/admin/purchases/create', 'PurchaseController@create');
$router->post('/admin/purchases/store', 'PurchaseController@store');
$router->get('/admin/purchases/show', 'PurchaseController@show');

// Point Routes
$router->get('/admin/points', 'PointController@index');
$router->post('/admin/points/store', 'PointController@store');
$router->post('/admin/points/delete', 'PointController@destroy');
$router->post('/admin/points/bulk-delete', 'PointController@bulkDestroy');
$router->post('/admin/points/clean-corrupted', 'PointController@cleanCorrupted');
$router->get('/admin/points/edit', 'PointController@edit');
$router->post('/admin/points/update', 'PointController@update');

// Customer Routes
$router->get('/admin/customers', 'CustomerController@index');
$router->get('/admin/customers/create', 'CustomerController@create');
$router->post('/admin/customers/store', 'CustomerController@store');
$router->get('/admin/customers/show', 'CustomerController@show');
$router->get('/admin/customers/edit', 'CustomerController@edit');
$router->post('/admin/customers/update', 'CustomerController@update');
$router->post('/admin/customers/delete', 'CustomerController@destroy');
$router->get('/admin/customers/history', 'CustomerController@history');
$router->post('/admin/customers/generate-pin', 'CustomerController@generatePin');
$router->post('/admin/customers/toggle-agent', 'CustomerController@toggleAgent');

// Order Routes
$router->get('/admin/orders', 'OrderController@index');
$router->get('/admin/orders/incomplete', 'OrderController@incompleteOrders');
$router->get('/admin/orders/incomplete/show', 'OrderController@showIncomplete');
$router->post('/admin/orders/incomplete/convert', 'OrderController@convertIncomplete');
$router->post('/admin/orders/incomplete/delete', 'OrderController@deleteIncomplete');
$router->get('/admin/orders/packaging', 'OrderController@packagingList');
$router->get('/admin/orders/create', 'OrderController@create');
$router->get('/admin/orders/show', 'OrderController@show');
$router->post('/admin/orders/store', 'OrderController@store');
$router->post('/admin/orders/change-status', 'OrderController@changeStatus');
$router->post('/admin/orders/assign-route', 'OrderController@assignRoute');
$router->post('/admin/orders/bulk-receive-packaging', 'OrderController@bulkReceivePackaging');
$router->get('/admin/orders/check-pending', 'OrderController@checkPending');
$router->post('/admin/orders/assign', 'OrderController@assign');
$router->get('/admin/orders/edit', 'OrderController@edit');
$router->post('/admin/orders/update', 'OrderController@update');
$router->get('/admin/orders/invoice', 'OrderController@invoice');
$router->get('/admin/orders/pos-receipt', 'OrderController@posReceipt');
$router->get('/admin/orders/label', 'OrderController@label');
$router->post('/admin/orders/adjust-amount', 'OrderController@adjustAmount');
$router->post('/admin/orders/adjust-item-weight', 'OrderController@adjustItemWeight');
$router->post('/admin/orders/update-notes', 'OrderController@updateNotes');
$router->get('/admin/orders/returns', 'OrderController@returns');
$router->post('/admin/orders/process-return', 'OrderController@processReturn');

// Delivery Man Management Routes (Admin)
$router->get('/admin/delivery-men', 'DeliveryManController@index');
$router->get('/admin/delivery-men/report', 'DeliveryManController@report');
$router->post('/admin/delivery-men/store', 'DeliveryManController@store');
$router->post('/admin/delivery-men/delete', 'DeliveryManController@destroy');
$router->post('/admin/delivery-men/change-password', 'DeliveryManController@changePassword');
$router->post('/admin/delivery-men/collect-cash', 'DeliveryManController@collectCash');
$router->get('/admin/delivery-men/collections', 'DeliveryManController@collectionsHistory');

$router->get('/admin/delivery-men/allocation', 'DeliveryManController@allocation');
$router->post('/admin/delivery-men/allocation/store', 'DeliveryManController@storeAllocation');
$router->post('/admin/delivery-men/allocation/delete', 'DeliveryManController@destroyAllocation');
$router->get('/admin/delivery-men/allocation/edit', 'DeliveryManController@editAllocation');
$router->post('/admin/delivery-men/allocation/update', 'DeliveryManController@updateAllocation');

// Delivery Man App Routes (App)
$router->get('/delivery/dashboard', 'DeliveryController@dashboard');
$router->get('/delivery/profile', 'DeliveryController@profile');
$router->get('/delivery/settings', 'DeliveryController@settings');
$router->post('/delivery/update-status', 'DeliveryController@updateStatus');
$router->post('/delivery/modify-order', 'DeliveryController@modifyOrder');
$router->post('/delivery/transfer-order', 'DeliveryController@transferOrder');
$router->post('/delivery/update-note', 'DeliveryController@updateNote');
$router->post('/delivery/update-location', 'DeliveryController@updateLocation');
$router->post('/delivery/change-password', 'DeliveryController@changePassword');
$router->get('/delivery/parcel-search', 'DeliveryController@parcelSearch');

// Field Sales Agent App Routes (Mobile Responsive Agent Portal)
$router->get('/agent/dashboard', 'AgentPortalController@dashboard');
$router->get('/agent/shop', 'AgentPortalController@shop');
$router->get('/agent/cart/data', 'AgentPortalController@cartData');
$router->post('/agent/cart/add', 'AgentPortalController@addToCart');
$router->post('/agent/cart/update', 'AgentPortalController@updateCart');
$router->post('/agent/cart/remove', 'AgentPortalController@removeFromCart');
$router->post('/agent/cart/clear', 'AgentPortalController@clearCart');
$router->get('/agent/checkout', 'AgentPortalController@checkout');
$router->post('/agent/place-order', 'AgentPortalController@placeOrder');
$router->get('/agent/orders/success', 'AgentPortalController@success');
$router->get('/agent/orders', 'AgentPortalController@orders');
$router->get('/agent/orders/show', 'AgentPortalController@showOrder');
$router->get('/agent/customers', 'AgentPortalController@customers');
$router->get('/agent/profile', 'AgentPortalController@profile');
$router->post('/agent/change-password', 'AgentPortalController@changePassword');
$router->get('/agent/api/customers/search', 'AgentPortalController@searchCustomers');
$router->post('/agent/api/customers/store', 'AgentPortalController@storeCustomer');
$router->get('/agent/api/zones', 'AgentPortalController@getZones');
$router->get('/agent/api/points', 'AgentPortalController@getPoints');

// Admin Field Agent Management Routes
$router->get('/admin/agents', 'AgentController@index');
$router->post('/admin/agents/store', 'AgentController@store');
$router->post('/admin/agents/update', 'AgentController@update');
$router->post('/admin/agents/assign-areas', 'AgentController@assignAreas');
$router->post('/admin/agents/toggle-status', 'AgentController@toggleStatus');
$router->get('/admin/agents/report', 'AgentController@report');

// Reports
$router->get('/admin/reports/stock', 'ReportController@stock');
$router->get('/admin/reports/sales', 'ReportController@sales');
$router->get('/admin/reports/visitors', 'ReportController@visitors');
$router->get('/admin/api/visitors', 'AdminController@apiVisitors');
$router->get('/admin/api/visitor-activity', 'AdminController@apiVisitorActivity');
$router->get('/admin/accounts', 'AccountController@index');

// Settings
$router->get('/admin/settings', 'SettingsController@index');
$router->get('/admin/settings/panel-links', 'SettingsController@panelLinks');
$router->post('/admin/settings/update', 'SettingsController@update');
$router->post('/admin/settings/clear-cache', 'SettingsController@clearCache');
$router->get('/admin/ecommerce-settings', 'SettingsController@ecommerce');
$router->post('/admin/ecommerce-settings/update', 'SettingsController@updateEcommerce');
$router->post('/admin/settings/test-sms', 'SettingsController@sendTestSms');
$router->post('/admin/settings/test-facebook-pixel', 'SettingsController@testFacebookPixel');
$router->post('/admin/api/test-facebook-pixel', 'SettingsController@testFacebookPixel');
$router->get('/admin/settings/units', 'SettingsController@units');
$router->post('/admin/settings/units/store', 'SettingsController@storeUnit');
$router->post('/admin/settings/units/delete', 'SettingsController@deleteUnit');
$router->get('/admin/settings/cleanup', 'SettingsController@cleanup');
$router->post('/admin/settings/cleanup/execute', 'SettingsController@executeCleanup');

// Marketing & Facebook Automation Routes
$router->get('/admin/marketing', 'MarketingController@index');
$router->get('/admin/marketing/settings', 'MarketingController@settings');
$router->post('/admin/marketing/settings/save', 'MarketingController@saveSettings');
$router->post('/admin/marketing/generate-daily', 'MarketingController@generateDaily');
$router->post('/admin/marketing/save-post', 'MarketingController@savePost');
$router->post('/admin/marketing/post-to-facebook', 'MarketingController@postToFacebook');
$router->post('/admin/marketing/delete-post', 'MarketingController@deletePost');
$router->post('/admin/marketing/api/generate-content', 'MarketingController@apiGenerateContent');
$router->post('/admin/marketing/api/price-changed-products', 'MarketingController@apiGetPriceChangedProducts');
$router->post('/admin/marketing/api/generate-ai-campaign', 'MarketingController@apiGenerateAiCampaign');
$router->post('/admin/marketing/api/generate-ai-image', 'MarketingController@apiGenerateAiImage');
$router->post('/admin/marketing/api/save-banner', 'MarketingController@apiSaveBanner');
$router->post('/admin/marketing/api/test-gemini', 'MarketingController@testGemini');
$router->post('/admin/marketing/api/test-facebook', 'MarketingController@testFacebook');
$router->post('/admin/marketing/api/test-post', 'MarketingController@apiTestPost');
$router->get('/admin/marketing/facebook-auth', 'MarketingController@facebookOAuthStart');
$router->get('/admin/marketing/facebook-callback', 'MarketingController@facebookOAuthCallback');
$router->post('/admin/marketing/api/save-facebook-page', 'MarketingController@apiSaveFacebookPage');
$router->post('/admin/marketing/api/fetch-facebook-pages', 'MarketingController@apiFetchPagesWithToken');
$router->post('/admin/marketing/disconnect-facebook', 'MarketingController@disconnectFacebookPage');
$router->get('/admin/marketing/cron-trigger', 'MarketingController@cronTrigger');
$router->get('/cron/marketing-auto-post', 'MarketingController@cronTrigger');

// Marketing Coupon & Promo Discount Routes
$router->get('/admin/marketing/coupons', 'CouponController@index');
$router->get('/admin/marketing/coupons/create', 'CouponController@create');
$router->post('/admin/marketing/coupons/store', 'CouponController@store');
$router->get('/admin/marketing/coupons/edit', 'CouponController@edit');
$router->post('/admin/marketing/coupons/update', 'CouponController@update');
$router->post('/admin/marketing/coupons/delete', 'CouponController@destroy');
$router->post('/admin/marketing/coupons/toggle', 'CouponController@toggleStatus');
$router->get('/admin/marketing/coupons/usages', 'CouponController@usages');

// Direct Aliases for /admin/coupons
$router->get('/admin/coupons', 'CouponController@index');
$router->get('/admin/coupons/create', 'CouponController@create');
$router->post('/admin/coupons/store', 'CouponController@store');
$router->get('/admin/coupons/edit', 'CouponController@edit');
$router->post('/admin/coupons/update', 'CouponController@update');
$router->post('/admin/coupons/delete', 'CouponController@destroy');
$router->post('/admin/coupons/toggle', 'CouponController@toggleStatus');
$router->get('/admin/coupons/usages', 'CouponController@usages');

// Promo Push Notification Routes (Admin & App API)
$router->get('/admin/notifications', 'NotificationController@index');
$router->get('/admin/notifications/create', 'NotificationController@create');
$router->post('/admin/notifications/store', 'NotificationController@store');
$router->get('/admin/notifications/edit', 'NotificationController@edit');
$router->post('/admin/notifications/update', 'NotificationController@update');
$router->post('/admin/notifications/delete', 'NotificationController@destroy');
$router->post('/admin/notifications/toggle', 'NotificationController@toggleStatus');
$router->post('/admin/notifications/broadcast', 'NotificationController@broadcast');

$router->get('/api/notifications/active', 'NotificationController@apiActive');
$router->post('/api/notifications/track-view', 'NotificationController@apiTrackView');
$router->post('/api/notifications/track-click', 'NotificationController@apiTrackClick');
$router->post('/api/notifications/subscribe', 'NotificationController@apiSubscribe');

// Delivery Man Management Routes
$router->get('/admin/delivery-men', 'DeliveryManController@index');
$router->post('/admin/delivery-men/store', 'DeliveryManController@store');
$router->post('/admin/delivery-men/delete', 'DeliveryManController@destroy');

// Dispatch & Smart Route Management
$router->get('/admin/dispatch', 'DispatchController@index');
$router->post('/admin/dispatch/bulk', 'DispatchController@bulkAction');
$router->post('/admin/dispatch/routes/save', 'DispatchController@saveRoute');
$router->post('/admin/dispatch/routes/delete', 'DispatchController@deleteRoute');
$router->post('/admin/dispatch/routes/starter', 'DispatchController@createStarterRoutes');
$router->post('/admin/dispatch/quick-assign-route', 'DispatchController@quickAssignRoute');
$router->post('/admin/dispatch/auto-match-routes', 'DispatchController@autoMatchRoutes');
$router->get('/admin/dispatch/route-sheet', 'DispatchController@routeSheet');

// User Management Routes
$router->get('/admin/users', 'UserController@index');
$router->post('/admin/users/store', 'UserController@store');
$router->get('/admin/users/edit', 'UserController@edit');
$router->post('/admin/users/update', 'UserController@update');
$router->post('/admin/users/toggle-status', 'UserController@toggleStatus');
$router->post('/admin/users/delete', 'UserController@destroy');
$router->post('/admin/users/create-employee', 'UserController@createQuickEmployee');

// HR & Employee Management Routes
$router->get('/admin/hr/employees', 'HrController@employees');
$router->get('/admin/hr/employees/create', 'HrController@createEmployee');
$router->post('/admin/hr/employees/store', 'HrController@storeEmployee');
$router->post('/admin/hr/employees/create-user', 'HrController@createQuickUser');
$router->get('/admin/hr/employees/show', 'HrController@showEmployee');
$router->get('/admin/hr/employees/edit', 'HrController@editEmployee');
$router->post('/admin/hr/employees/update', 'HrController@updateEmployee');
$router->post('/admin/hr/employees/delete', 'HrController@destroyEmployee');
$router->get('/admin/hr/departments', 'HrController@departments');
$router->post('/admin/hr/departments/store', 'HrController@storeDepartment');
$router->post('/admin/hr/departments/delete', 'HrController@destroyDepartment');
$router->post('/admin/hr/designations/store', 'HrController@storeDesignation');
$router->post('/admin/hr/designations/delete', 'HrController@destroyDesignation');
$router->get('/admin/hr/attendance', 'HrController@attendance');
$router->post('/admin/hr/attendance/store', 'HrController@storeAttendance');
$router->get('/admin/hr/attendance/report', 'HrController@attendanceReport');
$router->get('/admin/hr/leaves', 'HrController@leaves');
$router->post('/admin/hr/leaves/store', 'HrController@storeLeave');
$router->post('/admin/hr/leaves/update-status', 'HrController@updateLeaveStatus');
$router->post('/admin/hr/leaves/delete', 'HrController@destroyLeave');

// Payroll Management Routes
$router->get('/admin/payroll', 'PayrollController@index');
$router->post('/admin/payroll/generate', 'PayrollController@generate');
$router->get('/admin/payroll/payslip', 'PayrollController@payslip');
$router->post('/admin/payroll/mark-paid', 'PayrollController@markPaid');
$router->post('/admin/payroll/delete', 'PayrollController@destroy');

// Landing Page Builder & Facebook Ads Funnel Routes
$router->get('/admin/landing-pages', 'LandingPageController@adminIndex');
$router->get('/admin/landing-pages/create', 'LandingPageController@adminCreate');
$router->post('/admin/landing-pages/store', 'LandingPageController@adminStore');
$router->get('/admin/landing-pages/edit', 'LandingPageController@adminEdit');
$router->post('/admin/landing-pages/update', 'LandingPageController@adminUpdate');
$router->post('/admin/landing-pages/delete', 'LandingPageController@adminDelete');
$router->post('/admin/landing-pages/duplicate', 'LandingPageController@adminDuplicate');
$router->post('/admin/landing-pages/toggle', 'LandingPageController@adminToggleStatus');
$router->post('/admin/landing-pages/create-demo', 'LandingPageController@adminCreateDemo');
$router->get('/admin/landing-pages/product-variants', 'LandingPageController@adminProductVariantsApi');
$router->get('/admin/landing-pages/pixel-logs', 'LandingPageController@adminPixelLogs');
$router->post('/admin/landing-pages/pixel-test', 'LandingPageController@adminSendTestPixel');
$router->post('/admin/landing-pages/pixel-clear', 'LandingPageController@adminClearPixelLogs');
$router->get('/admin/landing-pages/callbacks', 'LandingPageController@adminCallbacks');
$router->post('/admin/landing-pages/callbacks/status', 'LandingPageController@adminCallbackStatus');

// Public Landing Page Funnel Routes (/lp/{slug} handled dynamically in Router.php)
$router->post('/lp/place-order', 'LandingPageController@placeOrder');
$router->post('/lp/callback-request', 'LandingPageController@submitCallback');
$router->get('/lp/thank-you', 'LandingPageController@thankYou');
$router->post('/api/lp/pixel-track', 'LandingPageController@apiTrackPixel');

$router->resolve();
