<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$isSuperAdmin = \Core\Auth::isAdmin();
$searchQuery  = $searchQuery ?? trim((string)($_GET['q'] ?? ''));
try {
    $incCount = (class_exists('\Models\IncompleteOrder')) ? (new \Models\IncompleteOrder())->count('incomplete') : 0;
} catch (\Throwable $e) {
    $incCount = 0;
}
?>

<?php if (!empty($_SESSION['success'])): ?>
    <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm font-bold flex items-center justify-between">
        <span>✅ <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></span>
        <button onclick="this.parentElement.remove()" class="text-emerald-600 font-black cursor-pointer">✕</button>
    </div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
    <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl text-sm font-bold flex items-center justify-between">
        <span>⚠️ <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></span>
        <button onclick="this.parentElement.remove()" class="text-rose-600 font-black cursor-pointer">✕</button>
    </div>
<?php endif; ?>

<div class="mb-6 flex flex-wrap justify-between items-center gap-4">
    <div>
        <h3 class="text-xl font-black text-secondary-800">Order Management</h3>
        <p class="text-xs text-secondary-500">Monitor and fulfill live customer consignments</p>
    </div>
    <div class="flex items-center gap-3">
        <a href="<?= $base ?>/admin/orders/incomplete" class="bg-amber-500 hover:bg-amber-600 text-white font-bold py-2 px-4 rounded-xl flex items-center transition-colors shadow-xs text-sm">
            <ion-icon name="alert-circle-outline" class="mr-2 text-lg"></ion-icon>
            <span>Incomplete Orders</span>
            <?php if ($incCount > 0): ?>
                <span class="ml-2 px-1.5 py-0.5 rounded-full bg-white text-amber-700 text-xs font-black"><?= $incCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= $base ?>/admin/orders/create" class="bg-primary-600 hover:bg-primary-700 text-white font-bold py-2 px-4 rounded-xl flex items-center transition-colors shadow-xs text-sm">
            <ion-icon name="cart-outline" class="mr-2 text-lg"></ion-icon>
            <span>New Order</span>
        </a>
    </div>
</div>

<!-- Search Bar -->
<form method="GET" action="<?= $base ?>/admin/orders" class="mb-4 bg-white p-3.5 rounded-xl border border-secondary-200 shadow-2xs flex flex-wrap items-center gap-2.5">
    <input type="hidden" name="status" value="<?= htmlspecialchars($currentStatus ?? 'all') ?>">
    <div class="relative flex-1 min-w-[220px]">
        <ion-icon name="search-outline" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-secondary-400 text-base"></ion-icon>
        <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="অর্ডার আইডি (#), কাস্টমারের নাম, মোবাইল নম্বর, ঠিকানা বা পণ্য খুঁজুন..." class="w-full pl-10 pr-4 py-2 rounded-xl border border-secondary-300 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500">
    </div>
    <button type="submit" class="px-5 py-2 rounded-xl bg-secondary-900 hover:bg-secondary-800 text-white text-sm font-bold transition cursor-pointer">
        সার্চ করুন
    </button>
    <?php if ($searchQuery !== ''): ?>
        <a href="<?= $base ?>/admin/orders?status=<?= urlencode($currentStatus ?? 'all') ?>" class="px-3.5 py-2 rounded-xl bg-secondary-100 hover:bg-secondary-200 text-secondary-700 text-sm font-bold">
            ✕ ক্লিয়ার
        </a>
    <?php endif; ?>
    <span class="text-xs font-bold text-secondary-500 ml-auto">মোট <?= count($orders) ?>টি অর্ডার</span>
</form>

<!-- Status Filters -->
<div class="mb-6 flex flex-wrap gap-2 items-center">
    <?php
    $statuses = [
        'all' => 'All Orders',
        'pending' => 'Pending',
        'processing' => 'Processing',
        'packaging' => 'Packaging',
        'dispatch' => 'Dispatch',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled'
    ];
    $currentStatus = $currentStatus ?? 'all';
    foreach ($statuses as $val => $label):
        $isActive = ($currentStatus === $val);
        $btnClass = $isActive 
            ? 'bg-primary-600 text-white font-bold shadow-sm' 
            : 'bg-white text-secondary-600 border border-secondary-200 hover:bg-secondary-50 hover:text-primary-600';
        $statusUrl = '?' . http_build_query(array_filter(['status' => $val, 'q' => $searchQuery]));
    ?>
        <a href="<?= htmlspecialchars($statusUrl) ?>" class="px-4 py-2 text-sm rounded-lg transition-colors <?= $btnClass ?>">
            <?= $label ?>
        </a>
    <?php endforeach; ?>

    <a href="<?= $base ?>/admin/orders/incomplete" class="px-4 py-2 text-sm rounded-lg transition-colors bg-amber-50 text-amber-800 border border-amber-300 hover:bg-amber-100 font-bold flex items-center gap-1.5 shadow-xs">
        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
        <span>Incomplete Orders (<?= $incCount ?>)</span>
    </a>
</div>

<div class="bg-white rounded-xl shadow-sm border border-secondary-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-secondary-600">
            <thead class="bg-secondary-50 text-secondary-500">
                <tr>
                    <th class="px-6 py-3 font-medium">Order ID</th>
                    <th class="px-6 py-3 font-medium">Customer</th>
                    <th class="px-6 py-3 font-medium">Agent</th>
                    <th class="px-6 py-3 font-medium">Amount</th>
                    <th class="px-6 py-3 font-medium">Status</th>
                    <th class="px-6 py-3 font-medium">Date</th>
                    <th class="px-6 py-3 font-medium text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-secondary-100">
                <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="7" class="px-6 py-8 text-center text-secondary-400">
                            No orders found.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): ?>
                        <tr class="hover:bg-secondary-50">
                            <td class="px-6 py-4 font-bold text-primary-600 hover:text-primary-800">
                                <a href="<?= $base ?>/admin/orders/show?id=<?php echo $o['id']; ?>">#<?php echo $o['id']; ?></a>
                            </td>
                            <td class="px-6 py-4 max-w-[260px]">
                                <?php
                                    $custAddr = trim((string)($o['delivery_address'] ?: ($o['customer_address'] ?? '')));
                                    $custPhone = trim((string)($o['contact_number'] ?: ($o['customer_phone'] ?? '')));
                                ?>
                                <div class="font-bold text-primary-600 hover:text-primary-800">
                                    <a href="<?= $base ?>/admin/orders/show?id=<?php echo $o['id']; ?>"><?php echo htmlspecialchars($o['customer_name']); ?></a>
                                </div>
                                <div class="text-xs font-mono font-semibold text-secondary-600 mt-0.5"><?php echo htmlspecialchars($custPhone); ?></div>
                                <?php if ($custAddr !== ''): ?>
                                    <div class="text-[11px] text-secondary-500 mt-1 leading-snug line-clamp-2" title="<?= htmlspecialchars($custAddr) ?>">
                                        📍 <?= htmlspecialchars($custAddr) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <?php if($o['delivery_man_name']): ?>
                                    <div class="flex items-center text-primary-700 bg-primary-50 px-2 py-1 rounded text-xs font-bold">
                                        <ion-icon name="bicycle-outline" class="mr-1"></ion-icon>
                                        <?php echo htmlspecialchars($o['delivery_man_name']); ?>
                                    </div>
                                <?php else: ?>
                                    <form action="<?= $base ?>/admin/orders/assign" method="POST" class="flex items-center">
                                        <input type="hidden" name="csrf_token" value="<?= \Core\CSRF::token() ?>">
                                        <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                        <select name="delivery_man_id" class="text-xs border border-secondary-300 rounded px-2 py-1 mr-1 focus:outline-none focus:border-primary-500 w-32">
                                            <option value="">Assign DM</option>
                                            <?php foreach ($deliveryMen as $dm): ?>
                                                <option value="<?php echo $dm['id']; ?>"><?php echo htmlspecialchars($dm['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="text-primary-600 hover:text-primary-800 p-1 cursor-pointer">
                                            <ion-icon name="arrow-forward-circle-outline" class="text-lg"></ion-icon>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 font-mono font-medium text-secondary-900">
                                <?php if (!empty($o['delivery_discount']) && floatval($o['delivery_discount']) > 0): ?>
                                    <div class="line-through text-xs text-secondary-400">৳ <?php echo number_format($o['original_amount'] ?? ($o['total_amount'] + $o['delivery_discount'])); ?></div>
                                    <div class="font-bold text-emerald-700">৳ <?php echo number_format($o['total_amount']); ?></div>
                                    <span class="inline-block text-[9px] font-bold text-red-600 bg-red-50 border border-red-200 px-1 py-0.2 rounded">
                                        -৳<?php echo number_format($o['delivery_discount']); ?> (<?php echo htmlspecialchars(ucfirst($o['amount_changed_by'] ?? 'staff')); ?>)
                                    </span>
                                <?php else: ?>
                                    ৳ <?php echo number_format($o['total_amount']); ?>
                                <?php endif; ?>
                                <?php if (!empty($o['rider_note']) || !empty($o['admin_note'])): ?>
                                    <span class="inline-block ml-1 text-primary-600 align-middle" title="<?php echo htmlspecialchars(!empty($o['rider_note']) ? 'Rider: ' . $o['rider_note'] : 'Admin: ' . $o['admin_note']); ?>">
                                        <ion-icon name="document-text" class="text-xs"></ion-icon>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <?php
                                    $st = !empty($o['status']) ? strtolower(trim($o['status'])) : 'pending';
                                    $statusColor = match($st) {
                                        'pending' => 'bg-amber-100 text-amber-800 border border-amber-200',
                                        'processing' => 'bg-blue-100 text-blue-800 border border-blue-200',
                                        'packed' => 'bg-indigo-100 text-indigo-800 border border-indigo-200',
                                        'shipped' => 'bg-cyan-100 text-cyan-800 border border-cyan-200',
                                        'out_for_delivery' => 'bg-purple-100 text-purple-800 border border-purple-200',
                                        'delivered' => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
                                        'cancelled' => 'bg-rose-100 text-rose-800 border border-rose-200',
                                        default => 'bg-secondary-100 text-secondary-800 border border-secondary-200'
                                    };
                                    $displayStatus = ucfirst(str_replace('_', ' ', $st ?: 'pending'));
                                ?>
                                <span class="<?php echo $statusColor; ?> px-2.5 py-1 rounded-full text-xs font-bold uppercase tracking-wide">
                                    <?php echo $displayStatus; ?>
                                </span>
                                <?php if (!empty($o['route_code'])): ?>
                                    <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-extrabold" title="<?= htmlspecialchars($o['route_name'] ?? '') ?>">
                                        <span>🗺️ <?= htmlspecialchars($o['route_code']) ?></span>
                                    </div>
                                <?php elseif (!in_array($st, ['delivered', 'cancelled', 'returned'], true)): ?>
                                    <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                        <span>⚠️ রুট সেট নেই</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-xs">
                                <?php echo date('M d, Y', strtotime($o['created_at'])); ?> <br>
                                <?php echo date('h:i A', strtotime($o['created_at'])); ?>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <?php if ($st === 'processing' || $st === 'pending'):
                                    $curRouteId = (int)($o['delivery_route_id'] ?? 0);
                                    $suggRoute  = $o['suggested_route'] ?? null;
                                    $preSelRouteId = $curRouteId > 0 ? $curRouteId : (int)($suggRoute['route']['id'] ?? 0);
                                ?>
                                    <div class="flex flex-col items-end gap-1.5 mb-2">
                                        <form action="<?= $base ?>/admin/orders/change-status" method="POST" class="inline-flex items-center gap-1 flex-wrap justify-end">
                                            <input type="hidden" name="csrf_token" value="<?= \Core\CSRF::token() ?>">
                                            <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                            <input type="hidden" name="status" value="packaging">
                                            <select name="delivery_route_id" required class="text-[11px] font-bold border <?= $preSelRouteId > 0 ? 'border-emerald-300 bg-emerald-50/50 text-emerald-900' : 'border-rose-300 bg-rose-50/50 text-rose-900' ?> rounded-lg px-2 py-1 focus:outline-none max-w-[140px]" title="অর্ডার কনফার্ম করতে ডেলিভারি রুট সিলেক্ট করুন">
                                                <option value="">-- রুট বাছুন * --</option>
                                                <?php foreach (($routes ?? []) as $rt): ?>
                                                    <option value="<?= (int)$rt['id'] ?>" <?= $preSelRouteId === (int)$rt['id'] ? 'selected' : '' ?>>
                                                        <?= ($curRouteId === 0 && $preSelRouteId === (int)$rt['id']) ? '✨ ' : '' ?><?= htmlspecialchars($rt['route_code'] . ' - ' . $rt['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="text-xs font-bold bg-emerald-500 hover:bg-emerald-600 text-white px-2.5 py-1 rounded-lg shadow-sm cursor-pointer">Confirm</button>
                                        </form>
                                        <div class="flex items-center justify-end gap-1.5">
                                            <form action="<?= $base ?>/admin/orders/change-status" method="POST" class="inline" onsubmit="return confirm('অর্ডার #<?= (int)$o['id'] ?> ক্যানসেল করবেন?');">
                                                <input type="hidden" name="csrf_token" value="<?= \Core\CSRF::token() ?>">
                                                <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                                <input type="hidden" name="status" value="cancelled">
                                                <button type="submit" class="text-xs bg-red-600 hover:bg-red-700 text-white px-2 py-1 rounded shadow-sm cursor-pointer">Cancel</button>
                                            </form>
                                            <a href="<?= $base ?>/admin/orders/edit?id=<?php echo $o['id']; ?>" class="text-xs bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded shadow-sm">Edit</a>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if ($isSuperAdmin): ?>
                                    <!-- Super Admin Only: Change ANY status (including Packaging -> Cancel or Delivered -> Pending/Processing) -->
                                    <form action="<?= $base ?>/admin/orders/change-status" method="POST" class="inline-flex items-center justify-end gap-1 mb-2" onsubmit="return confirm('🛡️ Super Admin Override: অর্ডার #<?= (int)$o['id'] ?> এর স্ট্যাটাস পরিবর্তন করতে চান?');">
                                        <input type="hidden" name="csrf_token" value="<?= \Core\CSRF::token() ?>">
                                        <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                        <input type="hidden" name="super_admin_override" value="1">
                                        <select name="status" class="text-[11px] font-bold border border-indigo-200 bg-indigo-50/70 text-indigo-900 rounded-lg px-2 py-1 focus:outline-none focus:ring-1 focus:ring-indigo-500 cursor-pointer" title="Super Admin Status Override">
                                            <?php
                                                $allOverrideOpts = [
                                                    'pending'          => 'Pending',
                                                    'processing'       => 'Processing',
                                                    'packaging'        => 'Packaging',
                                                    'dispatch'         => 'Dispatch',
                                                    'out_for_delivery' => 'Out for Delivery',
                                                    'delivered'        => 'Delivered',
                                                    'cancelled'        => 'Cancelled',
                                                ];
                                                foreach ($allOverrideOpts as $optVal => $optLabel):
                                            ?>
                                                <option value="<?= $optVal ?>" <?= $st === $optVal ? 'selected' : '' ?>><?= $optLabel ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="text-[11px] font-bold bg-indigo-600 hover:bg-indigo-700 text-white px-2 py-1 rounded-lg shadow-2xs cursor-pointer" title="স্ট্যাটাস আপডেট করুন">সেট</button>
                                    </form>
                                <?php endif; ?>

                                <div class="flex items-center justify-end gap-2">
                                    <a href="<?= $base ?>/admin/orders/pos-receipt?id=<?php echo $o['id']; ?>" target="_blank" class="p-1.5 text-emerald-600 hover:text-emerald-800 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition-colors flex items-center" title="Print 3&quot; POS Receipt">
                                        <ion-icon name="receipt-outline" class="text-base"></ion-icon>
                                    </a>
                                    <a href="<?= $base ?>/admin/orders/show?id=<?php echo $o['id']; ?>" class="text-primary-600 hover:text-primary-800 font-medium flex items-center">
                                        <ion-icon name="eye-outline" class="mr-1"></ion-icon> View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
