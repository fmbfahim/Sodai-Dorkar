<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$currentRole = $_SESSION['role'] ?? 'admin';
$currentUserName = $_SESSION['name'] ?? 'Admin';
$roleTitles = [
    'admin' => 'Super Admin',
    'manager' => 'Store Manager',
    'accountant' => 'Accountant',
    'staff' => 'General Staff',
    'agent' => 'Customer Agent',
    'delivery_man' => 'Delivery Rider'
];
$displayRole = $roleTitles[$currentRole] ?? ucfirst($currentRole);
$adminSiteTitle = class_exists('\Models\Setting') ? \Models\Setting::getValue('site_title', 'Fresh E mart') : 'Fresh E mart';

// Current active menu detection
$reqUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$currentPath = $reqUri;
if (!empty($base) && strpos($currentPath, $base) === 0) {
    $currentPath = substr($currentPath, strlen($base));
}
$currentPath = '/' . ltrim($currentPath, '/');
$currentPath = rtrim($currentPath, '/') ?: '/';

$isMenuActive = function($path, $exact = false) use ($currentPath) {
    if ($exact) {
        return $currentPath === $path;
    }
    return $currentPath === $path || strpos($currentPath, $path . '/') === 0;
};

// Top Header Active Menu Badge Label
$activeNavLabel = 'Dashboard';
if ($isMenuActive('/admin/orders/create', true)) {
    $activeNavLabel = 'New Order (POS)';
} elseif ($isMenuActive('/admin/orders/incomplete', true)) {
    $activeNavLabel = 'Incomplete Orders';
} elseif ($isMenuActive('/admin/orders/packaging', true)) {
    $activeNavLabel = 'Packaging List';
} elseif ($isMenuActive('/admin/orders/returns', true)) {
    $activeNavLabel = 'Returns & Damages';
} elseif ($isMenuActive('/admin/orders', true)) {
    $activeNavLabel = 'Orders (অর্ডার)';
} elseif ($isMenuActive('/admin/products/dashboard', true)) {
    $activeNavLabel = 'Product Dashboard';
} elseif ($isMenuActive('/admin/products/bulk-import', true)) {
    $activeNavLabel = 'Bulk Import';
} elseif ($isMenuActive('/admin/products/image-finder', true)) {
    $activeNavLabel = 'Auto Image Finder';
} elseif ($isMenuActive('/admin/products/shwapno-importer', true)) {
    $activeNavLabel = 'Shwapno Scraper';
} elseif ($isMenuActive('/admin/products/verification', true)) {
    $activeNavLabel = 'Verification';
} elseif ($isMenuActive('/admin/products/availability', true)) {
    $activeNavLabel = 'Availability';
} elseif ($isMenuActive('/admin/products/procurement', true)) {
    $activeNavLabel = 'Procurement List';
} elseif ($isMenuActive('/admin/products', false)) {
    $activeNavLabel = 'Products (পণ্যসমূহ)';
} elseif ($isMenuActive('/admin/categories', false)) {
    $activeNavLabel = 'Categories (ক্যাটাগরি)';
} elseif ($isMenuActive('/admin/brands', false)) {
    $activeNavLabel = 'Brands (ব্র্যান্ড)';
} elseif ($isMenuActive('/admin/warehouses', false)) {
    $activeNavLabel = 'Warehouses';
} elseif ($isMenuActive('/admin/areas', false)) {
    $activeNavLabel = 'Unions (Areas)';
} elseif ($isMenuActive('/admin/zones', false)) {
    $activeNavLabel = 'Zones';
} elseif ($isMenuActive('/admin/points', false)) {
    $activeNavLabel = 'Points';
} elseif ($isMenuActive('/admin/vendors', false)) {
    $activeNavLabel = 'Suppliers';
} elseif ($isMenuActive('/admin/purchases', false)) {
    $activeNavLabel = 'Stock In (Purchases)';
} elseif ($isMenuActive('/admin/customers', false)) {
    $activeNavLabel = 'Customers';
} elseif ($isMenuActive('/admin/delivery-men', false)) {
    $activeNavLabel = 'Delivery Riders';
} elseif ($isMenuActive('/admin/agents', false)) {
    $activeNavLabel = 'Sales Agents (এজেন্ট)';
} elseif ($isMenuActive('/admin/dispatch', false)) {
    $activeNavLabel = 'Dispatch Board';
} elseif ($isMenuActive('/admin/reports/visitors', true)) {
    $activeNavLabel = 'Visitor Report';
} elseif ($isMenuActive('/admin/reports/sales', true)) {
    $activeNavLabel = 'Sales Report';
} elseif ($isMenuActive('/admin/reports/stock', true)) {
    $activeNavLabel = 'Stock Alert';
} elseif ($isMenuActive('/admin/accounts', false)) {
    $activeNavLabel = 'Accounts Ledger';
} elseif ($isMenuActive('/admin/hr', false) || $isMenuActive('/admin/payroll', false)) {
    $activeNavLabel = 'HR & Payroll';
} elseif ($isMenuActive('/admin/users', false)) {
    $activeNavLabel = 'User Access Control';
} elseif ($isMenuActive('/admin/notifications', false)) {
    $activeNavLabel = 'প্রোমো পুশ নোটিফিকেশন';
} elseif ($isMenuActive('/admin/marketing/coupons', false) || $isMenuActive('/admin/coupons', false)) {
    $activeNavLabel = 'কুপন ও ডিসকাউন্ট (Coupons)';
} elseif ($isMenuActive('/admin/marketing', false)) {
    $activeNavLabel = 'Facebook Marketing (অটো-পোস্ট)';
} elseif ($isMenuActive('/admin/ecommerce-settings', false)) {
    $activeNavLabel = 'E-Commerce Config';
} elseif ($isMenuActive('/admin/settings', false)) {
    $activeNavLabel = 'Settings';
} elseif ($isMenuActive('/admin/profile', false)) {
    $activeNavLabel = 'Profile';
}

$navItemClass = function($path, $exact = false, $isSub = false) use ($isMenuActive) {
    $active = $isMenuActive($path, $exact);
    if ($isSub) {
        return $active 
            ? 'flex items-center px-4 py-1.5 text-xs rounded-xl bg-primary-100 text-primary-800 font-bold border-l-4 border-primary-600 pl-7 transition-colors group shadow-2xs' 
            : 'flex items-center px-4 py-1.5 text-xs rounded-xl text-secondary-600 hover:bg-primary-50 hover:text-primary-600 transition-colors group pl-8 font-medium';
    }
    return $active
        ? 'flex items-center px-4 py-2 rounded-xl bg-primary-50 text-primary-700 font-bold border-l-4 border-primary-600 shadow-2xs transition-colors group text-sm'
        : 'flex items-center px-4 py-2 rounded-xl text-secondary-600 hover:bg-primary-50 hover:text-primary-600 transition-colors group text-sm font-medium';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - <?= htmlspecialchars($adminSiteTitle) ?></title>
    <link href="<?= $base ?>/css/output.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body, button, input, select, textarea { font-family: 'Hind Siliguri', 'Outfit', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
    <!-- Ionicons for icons -->
    <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
    <script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>
    <!-- Alpine.js -->
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-secondary-50 font-sans text-secondary-900 flex min-h-screen">

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebarBackdrop" class="fixed inset-0 bg-secondary-900/50 z-40 hidden lg:hidden transition-opacity"></div>

    <!-- Sidebar -->
    <aside id="adminSidebar" class="w-64 bg-white border-r border-secondary-200 flex flex-col fixed h-full z-50 transition-transform duration-300 transform -translate-x-full lg:translate-x-0">
        <div class="p-5 flex items-center justify-between border-b border-secondary-100">
            <div>
                <a href="<?= $base ?>/admin/dashboard" class="text-2xl font-bold text-primary-600 tracking-tight block"><?= htmlspecialchars($adminSiteTitle) ?></a>
                <span class="text-[10px] uppercase font-bold tracking-wider px-2 py-0.5 rounded-full bg-primary-50 text-primary-700 inline-block mt-0.5">
                    <?= htmlspecialchars($displayRole) ?>
                </span>
            </div>
            <a href="<?= $base ?>/" target="_blank" title="View Storefront" class="p-1.5 text-secondary-400 hover:text-primary-600 rounded-lg hover:bg-secondary-50 transition-colors">
                <ion-icon name="open-outline" class="text-lg"></ion-icon>
            </a>
        </div>

        <?php
            $pathHas = function (array $prefixes) use ($currentPath): bool {
                foreach ($prefixes as $px) {
                    if ($currentPath === $px || strpos($currentPath, $px . '/') === 0) {
                        return true;
                    }
                }
                return false;
            };

            $openOrdersGroup    = $pathHas(['/admin/orders', '/admin/delivery-men']);
            $openProductsGroup  = $pathHas(['/admin/products', '/admin/categories', '/admin/brands', '/admin/vendors', '/admin/purchases']);
            $openMarketingGroup = $pathHas(['/admin/marketing', '/admin/coupons', '/admin/notifications', '/admin/landing-pages/pixel-logs', '/admin/landing-pages/callbacks']);
            $openCustomersGroup = $pathHas(['/admin/customers', '/admin/agents', '/admin/warehouses', '/admin/areas', '/admin/zones', '/admin/points']);
            $openReportsGroup   = $pathHas(['/admin/reports', '/admin/accounts']);
            $openAdminGroup     = $pathHas(['/admin/settings', '/admin/ecommerce-settings', '/admin/users', '/admin/hr', '/admin/payroll']);

            $subLinkClass = function ($targetPath, $exact = false) use ($isMenuActive) {
                if ($isMenuActive($targetPath, $exact)) {
                    return 'flex items-center px-3 py-1.5 rounded-lg bg-primary-50 text-primary-700 font-bold text-xs transition-colors';
                }
                return 'flex items-center px-3 py-1.5 rounded-lg text-secondary-600 hover:bg-secondary-50 hover:text-primary-600 font-medium text-xs transition-colors';
            };
        ?>

        <nav class="flex-1 overflow-y-auto py-3 px-2.5 space-y-1.5" style="scrollbar-width: thin;">
            <!-- Pinned Quick Access (Most Used Daily) -->
            <div class="space-y-0.5 pb-2 border-b border-secondary-100">
                <?php if (\Core\Auth::can('dashboard')): ?>
                    <a href="<?= $base ?>/admin/dashboard" class="<?= $navItemClass('/admin/dashboard', true) ?>">
                        <ion-icon name="grid-outline" class="text-lg mr-2.5"></ion-icon>
                        <span>Dashboard</span>
                    </a>
                <?php endif; ?>
                <?php if (\Core\Auth::can('orders')): ?>
                    <a href="<?= $base ?>/admin/orders" class="<?= $navItemClass('/admin/orders', true) ?>">
                        <ion-icon name="cart-outline" class="text-lg mr-2.5 text-emerald-600"></ion-icon>
                        <span class="font-semibold">Orders (অর্ডার)</span>
                    </a>
                <?php endif; ?>
                <?php if (\Core\Auth::can('dispatch')): ?>
                    <a href="<?= $base ?>/admin/dispatch" class="<?= $navItemClass('/admin/dispatch', false) ?> justify-between">
                        <span class="flex items-center">
                            <ion-icon name="paper-plane-outline" class="text-lg mr-2.5 text-indigo-600"></ion-icon>
                            <span class="font-semibold">রুট ও ডিসপ্যাচ</span>
                        </span>
                        <span class="px-1.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-extrabold">Routes</span>
                    </a>
                <?php endif; ?>
                <?php if (\Core\Auth::can('settings') || \Core\Auth::can('products')): ?>
                    <a href="<?= $base ?>/admin/landing-pages" class="<?= $navItemClass('/admin/landing-pages', true) ?> justify-between">
                        <span class="flex items-center">
                            <ion-icon name="rocket-outline" class="text-lg mr-2.5 text-emerald-600"></ion-icon>
                            <span class="font-semibold">ল্যান্ডিং পেজ</span>
                        </span>
                        <span class="px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-extrabold">FB Ads</span>
                    </a>
                <?php endif; ?>
            </div>

            <!-- Collapsible Group 1: Orders & Delivery -->
            <?php if (\Core\Auth::can('orders') || \Core\Auth::can('delivery_men')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="bicycle-outline" class="text-base text-primary-600"></ion-icon>
                        <span>অর্ডার ও ডেলিভারি</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openOrdersGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openOrdersGroup ? '' : 'hidden' ?>">
                    <?php if (\Core\Auth::can('orders')): ?>
                        <a href="<?= $base ?>/admin/orders/create" class="<?= $subLinkClass('/admin/orders/create', true) ?> text-primary-700 font-bold">+ নতুন অর্ডার (POS)</a>
                        <a href="<?= $base ?>/admin/orders/incomplete" class="<?= $subLinkClass('/admin/orders/incomplete', true) ?> justify-between">
                            <span>Incomplete Orders</span>
                            <span class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 text-[9px] font-black">Live</span>
                        </a>
                        <a href="<?= $base ?>/admin/orders/packaging" class="<?= $subLinkClass('/admin/orders/packaging', true) ?>">Packaging List</a>
                        <a href="<?= $base ?>/admin/orders/returns" class="<?= $subLinkClass('/admin/orders/returns', true) ?>">Returns & Damages</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('delivery_men')): ?>
                        <a href="<?= $base ?>/admin/delivery-men" class="<?= $subLinkClass('/admin/delivery-men', false) ?>">Delivery Men (রাইডার)</a>
                        <a href="<?= $base ?>/admin/delivery-men/allocation" class="<?= $subLinkClass('/admin/delivery-men/allocation', true) ?>">Area Allocations</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Collapsible Group 2: Products & Inventory -->
            <?php if (\Core\Auth::can('products') || \Core\Auth::can('categories_brands') || \Core\Auth::can('vendors_purchases')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="cube-outline" class="text-base text-emerald-600"></ion-icon>
                        <span>প্রোডাক্ট ও স্টক</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openProductsGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openProductsGroup ? '' : 'hidden' ?>">
                    <?php if (\Core\Auth::can('products')): ?>
                        <a href="<?= $base ?>/admin/products" class="<?= $subLinkClass('/admin/products', true) ?>">All Products</a>
                        <a href="<?= $base ?>/admin/products/dashboard" class="<?= $subLinkClass('/admin/products/dashboard', true) ?>">Product Dashboard</a>
                        <a href="<?= $base ?>/admin/products/procurement" class="<?= $subLinkClass('/admin/products/procurement', true) ?>">Procurement List</a>
                        <a href="<?= $base ?>/admin/products/availability" class="<?= $subLinkClass('/admin/products/availability', true) ?>">Availability</a>
                        <a href="<?= $base ?>/admin/products/verification" class="<?= $subLinkClass('/admin/products/verification', true) ?>">Verification</a>
                        <a href="<?= $base ?>/admin/products/bulk-import" class="<?= $subLinkClass('/admin/products/bulk-import', true) ?>">Bulk Import (CSV)</a>
                        <a href="<?= $base ?>/admin/products/image-finder" class="<?= $subLinkClass('/admin/products/image-finder', true) ?>">Auto Image Finder</a>
                        <a href="<?= $base ?>/admin/products/shwapno-importer" class="<?= $subLinkClass('/admin/products/shwapno-importer', true) ?>">Shwapno Scraper</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('categories_brands')): ?>
                        <a href="<?= $base ?>/admin/categories" class="<?= $subLinkClass('/admin/categories', false) ?>">Categories</a>
                        <a href="<?= $base ?>/admin/brands" class="<?= $subLinkClass('/admin/brands', false) ?>">Brands</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('vendors_purchases')): ?>
                        <a href="<?= $base ?>/admin/purchases" class="<?= $subLinkClass('/admin/purchases', false) ?>">Stock In (Purchases)</a>
                        <a href="<?= $base ?>/admin/vendors" class="<?= $subLinkClass('/admin/vendors', false) ?>">Suppliers</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Collapsible Group 3: Marketing & Tracking -->
            <?php if (\Core\Auth::can('settings') || \Core\Auth::can('notifications')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="megaphone-outline" class="text-base text-blue-600"></ion-icon>
                        <span>মার্কেটিং ও ট্র্যাকিং</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openMarketingGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openMarketingGroup ? '' : 'hidden' ?>">
                    <?php if (\Core\Auth::can('settings')): ?>
                        <a href="<?= $base ?>/admin/landing-pages/pixel-logs" class="<?= $subLinkClass('/admin/landing-pages/pixel-logs', true) ?> justify-between">
                            <span>পিক্সেল ট্র্যাকিং মনিটর</span>
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                        </a>
                        <a href="<?= $base ?>/admin/landing-pages/callbacks" class="<?= $subLinkClass('/admin/landing-pages/callbacks', true) ?>">কলব্যাক / রি-অর্ডার</a>
                        <a href="<?= $base ?>/admin/marketing/coupons" class="<?= $subLinkClass('/admin/marketing/coupons', false) ?>">কুপন ও ডিসকাউন্ট</a>
                        <a href="<?= $base ?>/admin/marketing" class="<?= $subLinkClass('/admin/marketing', true) ?>">Facebook Marketing</a>
                        <a href="<?= $base ?>/admin/ecommerce-settings?tab=marketing" class="<?= $subLinkClass('/admin/ecommerce-settings?tab=marketing', false) ?>">Pixel & CAPI সেটিংস</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('notifications') || \Core\Auth::can('settings')): ?>
                        <a href="<?= $base ?>/admin/notifications" class="<?= $subLinkClass('/admin/notifications', false) ?>">পুশ নোটিফিকেশন</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Collapsible Group 4: Customers & Locations -->
            <?php if (\Core\Auth::can('customers') || \Core\Auth::can('agents') || \Core\Auth::can('locations')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="people-outline" class="text-base text-teal-600"></ion-icon>
                        <span>কাস্টমার ও এলাকা</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openCustomersGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openCustomersGroup ? '' : 'hidden' ?>">
                    <?php if (\Core\Auth::can('customers')): ?>
                        <a href="<?= $base ?>/admin/customers" class="<?= $subLinkClass('/admin/customers', false) ?>">Customers (ক্রেতা)</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('agents')): ?>
                        <a href="<?= $base ?>/admin/agents" class="<?= $subLinkClass('/admin/agents', false) ?>">Sales Agents (এজেন্ট)</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('locations')): ?>
                        <a href="<?= $base ?>/admin/warehouses" class="<?= $subLinkClass('/admin/warehouses', false) ?>">Warehouses</a>
                        <a href="<?= $base ?>/admin/areas" class="<?= $subLinkClass('/admin/areas', false) ?>">Unions (Areas)</a>
                        <a href="<?= $base ?>/admin/zones" class="<?= $subLinkClass('/admin/zones', false) ?>">Zones</a>
                        <a href="<?= $base ?>/admin/points" class="<?= $subLinkClass('/admin/points', false) ?>">Points</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Collapsible Group 5: Reports & Accounts -->
            <?php if (\Core\Auth::can('reports')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="bar-chart-outline" class="text-base text-amber-600"></ion-icon>
                        <span>রিপোর্ট ও হিসাব</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openReportsGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openReportsGroup ? '' : 'hidden' ?>">
                    <a href="<?= $base ?>/admin/reports/visitors" class="<?= $subLinkClass('/admin/reports/visitors', true) ?>">Visitor Report</a>
                    <a href="<?= $base ?>/admin/reports/sales" class="<?= $subLinkClass('/admin/reports/sales', true) ?>">Sales Report</a>
                    <a href="<?= $base ?>/admin/reports/stock" class="<?= $subLinkClass('/admin/reports/stock', true) ?>">Stock Alert</a>
                    <a href="<?= $base ?>/admin/accounts" class="<?= $subLinkClass('/admin/accounts', false) ?>">Accounts Ledger</a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Collapsible Group 6: Settings, Users & HR -->
            <?php if (\Core\Auth::can('settings') || \Core\Auth::can('users') || \Core\Auth::can('hr') || \Core\Auth::can('payroll')): ?>
            <div class="sidebar-group">
                <button type="button" onclick="toggleSidebarGroup(this)" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-secondary-700 hover:bg-secondary-50 transition-colors cursor-pointer">
                    <span class="flex items-center gap-2">
                        <ion-icon name="settings-outline" class="text-base text-slate-600"></ion-icon>
                        <span>সেটিংস, ইউজার ও HR</span>
                    </span>
                    <ion-icon name="chevron-down-outline" class="sidebar-chevron text-sm text-secondary-400 transition-transform duration-200 <?= $openAdminGroup ? 'rotate-180' : '' ?>"></ion-icon>
                </button>
                <div class="sidebar-group-body pl-4 pr-1 pt-1 space-y-0.5 <?= $openAdminGroup ? '' : 'hidden' ?>">
                    <?php if (\Core\Auth::can('settings')): ?>
                        <a href="<?= $base ?>/admin/settings" class="<?= $subLinkClass('/admin/settings', true) ?>">General Settings</a>
                        <a href="<?= $base ?>/admin/settings/panel-links" class="<?= $subLinkClass('/admin/settings/panel-links', true) ?>">🔗 প্যানেল লগইন লিংক</a>
                        <a href="<?= $base ?>/admin/ecommerce-settings" class="<?= $subLinkClass('/admin/ecommerce-settings', true) ?>">E-Commerce Config</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('users')): ?>
                        <a href="<?= $base ?>/admin/users" class="<?= $subLinkClass('/admin/users', false) ?>">User Access Control</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('hr')): ?>
                        <a href="<?= $base ?>/admin/hr/employees" class="<?= $subLinkClass('/admin/hr/employees', false) ?>">Employees</a>
                        <a href="<?= $base ?>/admin/hr/attendance" class="<?= $subLinkClass('/admin/hr/attendance', true) ?>">Daily Attendance</a>
                        <a href="<?= $base ?>/admin/hr/leaves" class="<?= $subLinkClass('/admin/hr/leaves', true) ?>">Leave Requests</a>
                        <a href="<?= $base ?>/admin/hr/departments" class="<?= $subLinkClass('/admin/hr/departments', true) ?>">Departments</a>
                    <?php endif; ?>
                    <?php if (\Core\Auth::can('payroll')): ?>
                        <a href="<?= $base ?>/admin/payroll" class="<?= $subLinkClass('/admin/payroll', false) ?>">Payroll & Salary</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </nav>

        <!-- Clean Compact Footer -->
        <div class="p-3 border-t border-secondary-100 bg-white grid grid-cols-2 gap-2">
            <a href="<?= $base ?>/admin/profile" class="flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl bg-secondary-50 hover:bg-secondary-100 text-secondary-700 text-xs font-bold transition-colors">
                <ion-icon name="person-circle-outline" class="text-base"></ion-icon>
                <span>Profile</span>
            </a>
            <a href="<?= $base ?>/logout" class="flex items-center justify-center gap-1.5 px-2.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold transition-colors">
                <ion-icon name="log-out-outline" class="text-base"></ion-icon>
                <span>Logout</span>
            </a>
        </div>
        <script>
        function toggleSidebarGroup(btn) {
            var body = btn.nextElementSibling;
            var icon = btn.querySelector('.sidebar-chevron');
            if (!body) return;
            var willOpen = body.classList.contains('hidden');
            // Accordion behavior: close other groups for a clutter-free sidebar
            document.querySelectorAll('.sidebar-group-body').forEach(function(el) {
                if (el !== body) el.classList.add('hidden');
            });
            document.querySelectorAll('.sidebar-chevron').forEach(function(ic) {
                if (ic !== icon) ic.classList.remove('rotate-180');
            });
            body.classList.toggle('hidden', !willOpen);
            if (icon) icon.classList.toggle('rotate-180', willOpen);
        }
        </script>
    </aside>

    <!-- Main Content -->
    <main class="lg:ml-64 flex-1 min-w-0 p-4 lg:p-6 w-full lg:w-[calc(100%-16rem)] overflow-x-hidden transition-all duration-300">
        <header class="flex justify-between items-center mb-5 shrink-0 gap-2">
            <div class="flex items-center gap-3">
                <button id="sidebarToggle" class="lg:hidden p-2 -ml-2 rounded-xl text-secondary-600 hover:bg-secondary-100 focus:outline-none flex items-center justify-center">
                    <ion-icon name="menu-outline" class="text-2xl"></ion-icon>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-xl md:text-2xl font-bold text-secondary-800"><?php echo $title ?? 'Dashboard'; ?></h1>
                        <?php if (!empty($activeNavLabel) && trim(mb_strtolower($activeNavLabel)) !== trim(mb_strtolower($title ?? ''))): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-primary-100 text-primary-800 text-xs font-bold border border-primary-200 shadow-2xs">
                                <span class="w-1.5 h-1.5 rounded-full bg-primary-600 animate-pulse"></span>
                                <span><?= htmlspecialchars($activeNavLabel) ?></span>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-secondary-500 text-xs mt-0.5 hidden md:block">Logged in as <strong class="text-secondary-800"><?= htmlspecialchars($currentUserName) ?></strong> (<?= htmlspecialchars($displayRole) ?>)</p>
                </div>
            </div>
            <div class="flex items-center gap-2 md:gap-3">
                <?php if (\Core\Auth::can('vendors_purchases')): ?>
                    <a href="<?= $base ?>/admin/purchases/create" class="bg-white border border-secondary-200 hover:bg-secondary-50 text-secondary-700 font-medium py-1.5 px-3 md:py-2 md:px-3.5 rounded-xl flex items-center transition-colors shadow-xs text-xs md:text-sm">
                        <ion-icon name="cart-outline" class="md:mr-1.5 text-base"></ion-icon>
                        <span class="hidden sm:inline">Stock In</span>
                    </a>
                <?php endif; ?>

                <?php if (\Core\Auth::can('orders')): ?>
                    <a href="<?= $base ?>/admin/orders/create" class="bg-primary-600 hover:bg-primary-700 text-white font-bold py-1.5 px-3 md:py-2 md:px-3.5 rounded-xl flex items-center transition-colors shadow-xs text-xs md:text-sm">
                        <ion-icon name="add-circle-outline" class="md:mr-1.5 text-base"></ion-icon>
                        <span class="hidden sm:inline">New Order</span>
                    </a>
                <?php endif; ?>

                <div class="w-9 h-9 rounded-xl bg-primary-100 text-primary-700 font-bold flex items-center justify-center text-sm shadow-xs uppercase">
                    <?= mb_substr($currentUserName, 0, 1) ?>
                </div>
            </div>
        </header>

        <!-- Global Alerts -->
        <?php if (!empty($_SESSION['error'])): ?>
            <div class="mb-6 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-3">
                    <ion-icon name="alert-circle" class="text-2xl text-red-500 shrink-0"></ion-icon>
                    <span class="font-medium"><?= htmlspecialchars($_SESSION['error']); ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-red-400 hover:text-red-700 text-lg">
                    <ion-icon name="close-outline"></ion-icon>
                </button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <?php if (!empty($_SESSION['success'])): ?>
            <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-3">
                    <ion-icon name="checkmark-circle" class="text-2xl text-emerald-600 shrink-0"></ion-icon>
                    <span class="font-medium"><?= htmlspecialchars($_SESSION['success']); ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-emerald-700 text-lg">
                    <ion-icon name="close-outline"></ion-icon>
                </button>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <!-- Dynamic Content -->
        <?php echo $content ?? ''; ?>
        
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('adminSidebar');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebarBackdrop = document.getElementById('sidebarBackdrop');

            function toggleSidebar() {
                sidebar.classList.toggle('-translate-x-full');
                sidebarBackdrop.classList.toggle('hidden');
            }

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

            if (sidebarBackdrop) {
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>
