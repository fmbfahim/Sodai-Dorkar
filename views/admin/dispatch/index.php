<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$csrfToken = \Core\CSRF::token();

$colorStyles = [
    'emerald' => ['card' => 'border-emerald-200 bg-emerald-50/40', 'badge' => 'bg-emerald-600 text-white', 'pill' => 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-600 hover:text-white'],
    'blue'    => ['card' => 'border-blue-200 bg-blue-50/40',       'badge' => 'bg-blue-600 text-white',    'pill' => 'bg-blue-50 text-blue-800 border-blue-200 hover:bg-blue-600 hover:text-white'],
    'amber'   => ['card' => 'border-amber-200 bg-amber-50/40',     'badge' => 'bg-amber-500 text-slate-950','pill' => 'bg-amber-50 text-amber-900 border-amber-300 hover:bg-amber-500 hover:text-slate-950'],
    'purple'  => ['card' => 'border-purple-200 bg-purple-50/40',   'badge' => 'bg-purple-600 text-white',  'pill' => 'bg-purple-50 text-purple-800 border-purple-200 hover:bg-purple-600 hover:text-white'],
    'rose'    => ['card' => 'border-rose-200 bg-rose-50/40',       'badge' => 'bg-rose-600 text-white',    'pill' => 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-600 hover:text-white'],
    'cyan'    => ['card' => 'border-cyan-200 bg-cyan-50/40',       'badge' => 'bg-cyan-600 text-white',    'pill' => 'bg-cyan-50 text-cyan-800 border-cyan-200 hover:bg-cyan-600 hover:text-white'],
];
?>

<div class="max-w-7xl mx-auto space-y-5 pb-12">

    <!-- Flash Alerts -->
    <?php if (!empty($_SESSION['success'])): ?>
        <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-bold flex items-center justify-between">
            <span><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="font-black text-emerald-600 cursor-pointer">✕</button>
        </div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
        <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm font-bold flex items-center justify-between">
            <span>⚠️ <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="font-black text-rose-600 cursor-pointer">✕</button>
        </div>
    <?php endif; ?>

    <!-- Top Action Header -->
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center text-2xl shrink-0">🗺️</span>
            <div>
                <h1 class="text-lg sm:text-xl font-extrabold text-slate-900">রুট ও স্মার্ট ডিসপ্যাচ বোর্ড (Route Dispatch)</h1>
                <p class="text-xs text-slate-500 mt-0.5">ইউনিয়ন/জোন বাছাই ছাড়াই ঠিকানা দেখে ১ ক্লিকে বা অটো-কীওয়ার্ডে ৪ দিকে ৪ রাইডার অ্যাসাইন ও রুট শিট প্রিন্ট করুন।</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if (empty($routes)): ?>
                <form method="POST" action="<?= $base ?>/admin/dispatch/routes/starter" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                    <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold shadow-xs cursor-pointer">
                        🚀 ৪ দিকের স্টার্টার রুট তৈরি করুন
                    </button>
                </form>
            <?php elseif ($autoMatchableCount > 0): ?>
                <form method="POST" action="<?= $base ?>/admin/dispatch/auto-match-routes" class="inline" onsubmit="return confirm('ঠিকানার কীওয়ার্ড মিলিয়ে <?= (int)$autoMatchableCount ?>টি অর্ডার অটোমেটিক সংশ্লিষ্ট রুট ও রাইডারে অ্যাসাইন করবেন?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                    <input type="hidden" name="mark_out_for_delivery" value="1">
                    <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-sm flex items-center gap-1.5 cursor-pointer">
                        <span>⚡ স্মার্ট অটো-অ্যাসাইন (<?= (int)$autoMatchableCount ?>টি ম্যাচ)</span>
                    </button>
                </form>
            <?php endif; ?>
            <button type="button" onclick="openRouteModal(null)" class="px-3.5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-xs cursor-pointer">
                + নতুন রুট যোগ করুন
            </button>
        </div>
    </div>

    <!-- Delivery Route Cards Grid (4 Directions Overview) -->
    <?php if (!empty($routes)): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <?php foreach ($routes as $r):
            $rid   = (int)$r['id'];
            $st    = $routeStats[$rid] ?? ['count' => 0, 'cod_total' => 0];
            $cs    = $colorStyles[$r['color'] ?? 'emerald'] ?? $colorStyles['emerald'];
            $isSel = ((string)$routeFilter === (string)$rid);
        ?>
        <div class="rounded-2xl border-2 p-4 transition flex flex-col justify-between gap-3 <?= $cs['card'] ?> <?= $isSel ? 'ring-2 ring-slate-900 shadow-md' : 'hover:shadow-sm' ?>">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $cs['badge'] ?>">
                        <?= htmlspecialchars($r['route_code']) ?>
                    </span>
                    <div class="flex items-center gap-1">
                        <button type="button" onclick='openRouteModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="p-1.5 rounded-lg bg-white/90 hover:bg-white text-slate-600 border border-slate-200 text-xs cursor-pointer" title="রুট ও রাইডার এডিট">✏️</button>
                        <a href="<?= $base ?>/admin/dispatch/route-sheet?route_id=<?= $rid ?>" target="_blank" class="p-1.5 rounded-lg bg-white/90 hover:bg-white text-slate-800 border border-slate-200 text-xs font-bold" title="রাইডার রুট শিট প্রিন্ট">🖨️</a>
                    </div>
                </div>
                <div class="text-sm font-extrabold text-slate-900 leading-snug"><?= htmlspecialchars($r['name']) ?></div>
                <div class="text-xs font-bold text-slate-600 flex items-center gap-1">
                    <span>🛵</span>
                    <span><?= !empty($r['rider_name']) ? htmlspecialchars($r['rider_name']) : '<span class="text-rose-600">রাইডার সেট করা নেই</span>' ?></span>
                </div>
                <?php if (!empty($r['keywords'])): ?>
                    <div class="text-[10px] text-slate-500 line-clamp-2" title="<?= htmlspecialchars($r['keywords']) ?>">
                        🔍 <?= htmlspecialchars($r['keywords']) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="pt-2.5 border-t border-slate-200/70 flex items-center justify-between gap-2">
                <div>
                    <div class="text-lg font-black text-slate-900 leading-none"><?= (int)$st['count'] ?> <span class="text-[11px] font-bold text-slate-500">পার্সেল</span></div>
                    <div class="text-[11px] font-bold text-emerald-700 mt-0.5">COD: ৳<?= number_format($st['cod_total'], 0) ?></div>
                </div>
                <a href="<?= $base ?>/admin/dispatch?route_id=<?= $isSel ? 'all' : $rid ?>" class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition <?= $isSel ? 'bg-slate-900 text-white' : 'bg-white text-slate-800 border border-slate-200 hover:bg-slate-100' ?>">
                    <?= $isSel ? 'সব দেখুন' : 'অর্ডার দেখুন →' ?>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Filter Bar + Bulk Assign Toolbar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-3">
        <!-- Row 1: Route & Status Filter Tabs + Search -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                <a href="<?= $base ?>/admin/dispatch?route_id=all&status=<?= urlencode($statusFilter) ?>" class="px-3 py-1.5 rounded-xl font-bold transition <?= $routeFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                    সব সক্রিয় (<?= (int)$totalActiveCount ?>)
                </a>
                <a href="<?= $base ?>/admin/dispatch?route_id=unassigned&status=<?= urlencode($statusFilter) ?>" class="px-3 py-1.5 rounded-xl font-bold transition <?= $routeFilter === 'unassigned' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100' ?>">
                    ⚠️ রুট বাকি (<?= (int)$unassignedCount ?>)
                </a>
                <?php foreach ($routes as $r): ?>
                    <a href="<?= $base ?>/admin/dispatch?route_id=<?= (int)$r['id'] ?>&status=<?= urlencode($statusFilter) ?>" class="px-3 py-1.5 rounded-xl font-bold transition <?= (string)$routeFilter === (string)$r['id'] ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                        <?= htmlspecialchars($r['route_code']) ?> (<?= (int)($routeStats[(int)$r['id']]['count'] ?? 0) ?>)
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="<?= $base ?>/admin/dispatch" class="flex items-center gap-2">
                <input type="hidden" name="route_id" value="<?= htmlspecialchars((string)$routeFilter) ?>">
                <select name="status" onchange="this.form.submit()" class="px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs font-bold bg-white">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>সব স্ট্যাটাস</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="processing" <?= $statusFilter === 'processing' ? 'selected' : '' ?>>Processing</option>
                    <option value="packaging" <?= $statusFilter === 'packaging' ? 'selected' : '' ?>>Packaging</option>
                    <option value="dispatch" <?= $statusFilter === 'dispatch' ? 'selected' : '' ?>>Dispatch</option>
                    <option value="out_for_delivery" <?= $statusFilter === 'out_for_delivery' ? 'selected' : '' ?>>Out for Delivery</option>
                </select>
                <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="ঠিকানা, ফোন বা #ID..." class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs w-44 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold cursor-pointer">খুঁজুন</button>
            </form>
        </div>

        <!-- Row 2: Bulk Route & Rider Assignment Toolbar -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2.5 text-xs">
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" id="selectAllOrders" onclick="toggleAllDispatch(this)" class="w-4 h-4 accent-indigo-600 rounded">
                <span>সব সিলেক্ট করুন (<span id="selected-count">0</span>)</span>
            </label>

            <div class="flex flex-wrap items-center gap-2">
                <?php if (!empty($routes)): ?>
                <select form="dispatchBulkForm" name="bulk_route_id" class="px-3 py-1.5 rounded-xl border border-indigo-300 bg-indigo-50/50 text-xs font-bold text-indigo-950">
                    <option value="">-- সিলেক্টেড অর্ডার রুটে দিন --</option>
                    <?php foreach ($routes as $r): ?>
                        <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['route_code'] . ' - ' . $r['name']) ?><?= !empty($r['rider_name']) ? (' (' . htmlspecialchars($r['rider_name']) . ')') : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-600 cursor-pointer">
                    <input form="dispatchBulkForm" type="checkbox" name="mark_out_for_delivery" value="1" checked class="accent-emerald-600">
                    <span>Out for Delivery</span>
                </label>
                <button form="dispatchBulkForm" type="submit" name="action" value="assign_route" class="px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold cursor-pointer">
                    🗺️ রুট ও রাইডার অ্যাসাইন
                </button>
                <?php endif; ?>

                <select form="dispatchBulkForm" name="delivery_man_id" class="px-2.5 py-1.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold">
                    <option value="">-- শুধু রাইডার --</option>
                    <?php foreach ($deliveryMen as $dm): ?>
                        <option value="<?= (int)$dm['id'] ?>"><?= htmlspecialchars($dm['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button form="dispatchBulkForm" type="submit" name="action" value="assign_delivery" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold cursor-pointer">
                    🛵 রাইডার দিন
                </button>
            </div>
        </div>
    </div>

    <!-- Orders Dispatch Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <form id="dispatchBulkForm" action="<?= $base ?>/admin/dispatch/bulk" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                        <th class="p-3.5 w-10 text-center">#</th>
                        <th class="p-3.5">অর্ডার ও স্ট্যাটাস</th>
                        <th class="p-3.5">কাস্টমার ও সম্পূর্ণ ঠিকানা (দেখে রুট দিন)</th>
                        <th class="p-3.5">পণ্য ও বিল</th>
                        <th class="p-3.5">বর্তমান রুট ও রাইডার</th>
                        <th class="p-3.5 text-right">১-ক্লিক রুট অ্যাসাইন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="6" class="p-10 text-center text-slate-400">এই ফিল্টারে কোনো সক্রিয় অর্ডার নেই।</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order):
                            $oid = (int)$order['id'];
                            $fullAddr = trim((string)($order['delivery_address'] ?: ($order['customer_address'] ?? '')));
                            $phone = trim((string)($order['contact_number'] ?: ($order['customer_phone'] ?? '')));
                            $st = strtolower(trim((string)($order['status'] ?? 'pending')));
                            $curRouteId = !empty($order['delivery_route_id']) ? (int)$order['delivery_route_id'] : 0;
                            $suggested = $order['suggested_match'] ?? null;
                        ?>
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="p-3.5 text-center align-top">
                                <input form="dispatchBulkForm" type="checkbox" name="order_ids[]" value="<?= $oid ?>" onchange="updateSelectedCount()" class="order-check w-4 h-4 accent-indigo-600 rounded cursor-pointer">
                            </td>
                            <td class="p-3.5 align-top whitespace-nowrap">
                                <a href="<?= $base ?>/admin/orders/show?id=<?= $oid ?>" class="text-sm font-black text-indigo-700 hover:underline">#<?= $oid ?></a>
                                <div class="text-[10px] text-slate-400 mt-0.5"><?= date('d M, h:i A', strtotime($order['created_at'])) ?></div>
                                <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $st === 'out_for_delivery' ? 'bg-purple-100 text-purple-800' : ($st === 'packaging' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800') ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $st)) ?>
                                </span>
                            </td>
                            <td class="p-3.5 align-top max-w-sm">
                                <div class="font-extrabold text-slate-900"><?= htmlspecialchars($order['customer_name'] ?? 'Guest') ?> <span class="font-mono font-bold text-emerald-700 ml-1"><?= htmlspecialchars($phone) ?></span></div>
                                <div class="mt-1 p-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 font-semibold leading-snug">
                                    📍 <?= htmlspecialchars($fullAddr !== '' ? $fullAddr : 'ঠিকানা দেওয়া নেই') ?>
                                </div>
                                <?php if ($suggested && !$curRouteId): ?>
                                    <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-[10px] font-extrabold text-emerald-800">
                                        <span>✨ স্মার্ট সাজেশন:</span>
                                        <span><?= htmlspecialchars($suggested['route']['route_code']) ?> (ম্যাচ: "<?= htmlspecialchars($suggested['matched_keyword']) ?>")</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="p-3.5 align-top max-w-[200px]">
                                <div class="font-black text-sm text-slate-900">৳<?= number_format((float)$order['total_amount'], 0) ?></div>
                                <?php if (!empty($order['items_summary'])): ?>
                                    <div class="text-[11px] text-slate-500 mt-0.5 line-clamp-2" title="<?= htmlspecialchars($order['items_summary']) ?>">
                                        📦 <?= htmlspecialchars($order['items_summary']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="p-3.5 align-top whitespace-nowrap">
                                <?php if ($curRouteId > 0):
                                    $rc = $colorStyles[$order['route_color'] ?? 'emerald'] ?? $colorStyles['emerald'];
                                ?>
                                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $rc['badge'] ?>">
                                        <?= htmlspecialchars($order['route_code']) ?>
                                    </span>
                                    <div class="text-[11px] font-bold text-slate-700 mt-1"><?= htmlspecialchars($order['route_name']) ?></div>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">রুট সেট হয়নি</span>
                                <?php endif; ?>
                                <?php if (!empty($order['delivery_man_name'])): ?>
                                    <div class="text-[11px] font-extrabold text-blue-700 mt-1">🛵 <?= htmlspecialchars($order['delivery_man_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="p-3.5 align-top text-right">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <?php foreach ($routes as $r):
                                        $rid = (int)$r['id'];
                                        $rc  = $colorStyles[$r['color'] ?? 'emerald'] ?? $colorStyles['emerald'];
                                        $isCurrent = ($curRouteId === $rid);
                                        $isSugg = ($suggested && (int)$suggested['route']['id'] === $rid);
                                    ?>
                                    <form method="POST" action="<?= $base ?>/admin/dispatch/quick-assign-route" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                                        <input type="hidden" name="route_id" value="<?= $rid ?>">
                                        <input type="hidden" name="mark_out_for_delivery" value="1">
                                        <button type="submit"
                                                class="px-2.5 py-1 rounded-lg border text-[11px] font-extrabold transition cursor-pointer <?= $isCurrent ? ($rc['badge'] . ' border-transparent shadow-xs') : ($rc['pill'] . ($isSugg ? ' ring-2 ring-emerald-400' : '')) ?>"
                                                title="<?= htmlspecialchars($r['name'] . (!empty($r['rider_name']) ? (' — ' . $r['rider_name']) : '')) ?>">
                                            <?= $isCurrent ? '✓ ' : ($isSugg ? '✨ ' : '') ?><?= htmlspecialchars($r['route_code']) ?>
                                        </button>
                                    </form>
                                    <?php endforeach; ?>
                                    <a href="<?= $base ?>/admin/orders/pos-receipt?id=<?= $oid ?>" target="_blank" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold" title="POS রসিদ প্রিন্ট">🧾</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create / Edit Route Modal -->
<div id="route-modal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs items-center justify-center p-4" onclick="closeRouteModal()">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 space-y-4" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 id="route-modal-title" class="text-base font-extrabold text-slate-900">🗺️ নতুন ডেলিভারি রুট তৈরি করুন</h2>
            <button type="button" onclick="closeRouteModal()" class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 font-bold cursor-pointer">✕</button>
        </div>

        <form method="POST" action="<?= $base ?>/admin/dispatch/routes/save" class="space-y-3.5 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
            <input type="hidden" name="route_id" id="rm_id" value="">

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">রুট কোড *</label>
                    <input type="text" name="route_code" id="rm_code" required placeholder="রুট ১" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold">
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">রুটের নাম / দিক *</label>
                    <input type="text" name="name" id="rm_name" required placeholder="যেমন: হাজীগঞ্জ ও শাহরাস্তি দিক" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">🛵 এই রুটের রাইডার</label>
                    <select name="default_rider_id" id="rm_rider" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold">
                        <option value="">-- পরে ঠিক করবো --</option>
                        <?php foreach ($deliveryMen as $dm): ?>
                            <option value="<?= (int)$dm['id'] ?>"><?= htmlspecialchars($dm['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">🎨 রঙ (ব্যাজ কালার)</label>
                    <select name="color" id="rm_color" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold">
                        <option value="emerald">সবুজ (Emerald)</option>
                        <option value="blue">নীল (Blue)</option>
                        <option value="amber">সোনালি (Amber)</option>
                        <option value="purple">বেগুনি (Purple)</option>
                        <option value="rose">লালচে (Rose)</option>
                        <option value="cyan">আকাশি (Cyan)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">🔍 অটো-ম্যাচ এলাকার কীওয়ার্ড (কমা দিয়ে লিখুন — বাংলা বা ইংরেজি)</label>
                <textarea name="keywords" id="rm_keywords" rows="3" placeholder="যেমন: হাজীগঞ্জ, শাহরাস্তি, বাকিলা, বলাখাল, দেবপুর, hajiganj" class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
                <p class="text-[11px] text-slate-500 mt-1">কাস্টমারের ডেলিভারি ঠিকানায় এই শব্দগুলোর যেকোনো একটি থাকলেই সিস্টেম অটোমেটিক এই রুটটি সাজেস্ট ও অ্যাসাইন করবে!</p>
            </div>

            <label id="rm_sync_wrap" class="hidden items-center gap-2 p-2.5 rounded-xl bg-indigo-50 border border-indigo-200 font-bold text-indigo-900 cursor-pointer">
                <input type="checkbox" name="sync_active_orders" value="1" class="accent-indigo-600">
                <span>এই রুটে থাকা সব সক্রিয় অর্ডারের রাইডারও সাথে সাথে পরিবর্তন করুন</span>
            </label>

            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                <button type="button" id="rm_delete_btn" onclick="deleteCurrentRoute()" class="hidden px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold cursor-pointer">🗑️ রুট মুছুন</button>
                <div class="flex items-center gap-2 ml-auto">
                    <button type="button" onclick="closeRouteModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold cursor-pointer">💾 সেভ করুন</button>
                </div>
            </div>
        </form>

        <form id="delete-route-form" method="POST" action="<?= $base ?>/admin/dispatch/routes/delete" class="hidden">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
            <input type="hidden" name="route_id" id="rm_delete_id" value="">
        </form>
    </div>
</div>

<script>
function toggleAllDispatch(src) {
    document.querySelectorAll('.order-check').forEach(cb => { cb.checked = src.checked; });
    updateSelectedCount();
}
function updateSelectedCount() {
    const cnt = document.querySelectorAll('.order-check:checked').length;
    const el = document.getElementById('selected-count');
    if (el) el.textContent = cnt;
}
function openRouteModal(route) {
    const m = document.getElementById('route-modal');
    document.getElementById('route-modal-title').textContent = route ? ('✏️ রুট এডিট: ' + route.route_code) : '🗺️ নতুন ডেলিভারি রুট তৈরি করুন';
    document.getElementById('rm_id').value = route ? route.id : '';
    document.getElementById('rm_code').value = route ? route.route_code : '';
    document.getElementById('rm_name').value = route ? route.name : '';
    document.getElementById('rm_rider').value = route && route.default_rider_id ? route.default_rider_id : '';
    document.getElementById('rm_color').value = route && route.color ? route.color : 'emerald';
    document.getElementById('rm_keywords').value = route && route.keywords ? route.keywords : '';
    document.getElementById('rm_delete_id').value = route ? route.id : '';
    document.getElementById('rm_delete_btn').classList.toggle('hidden', !route);
    const syncWrap = document.getElementById('rm_sync_wrap');
    if (route) { syncWrap.classList.remove('hidden'); syncWrap.classList.add('flex'); }
    else { syncWrap.classList.add('hidden'); syncWrap.classList.remove('flex'); }
    m.classList.remove('hidden');
    m.classList.add('flex');
}
function closeRouteModal() {
    const m = document.getElementById('route-modal');
    m.classList.add('hidden');
    m.classList.remove('flex');
}
function deleteCurrentRoute() {
    if (confirm('এই রুটটি মুছে ফেলবেন? (রুটের অর্ডারগুলো মুছবে না, শুধু রুট-ট্যাগ সরে যাবে)')) {
        document.getElementById('delete-route-form').submit();
    }
}
</script>
