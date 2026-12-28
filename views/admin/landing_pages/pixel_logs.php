<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';

$trackedEvents = [
    'PageView'         => ['label' => 'PageView', 'desc' => 'পেজ ভিজিটে', 'icon' => '👁️', 'color' => 'blue'],
    'ViewContent'      => ['label' => 'ViewContent', 'desc' => 'প্রোডাক্ট ভিউ', 'icon' => '📦', 'color' => 'cyan'],
    'AddToCart'        => ['label' => 'AddToCart', 'desc' => 'স্ক্রল শুরুতে', 'icon' => '🛒', 'color' => 'amber'],
    'ScrollDepth'      => ['label' => 'ScrollDepth', 'desc' => '২৫/৫০/৭৫/৯০% স্ক্রল', 'icon' => '📜', 'color' => 'slate'],
    'TimeOnPage'       => ['label' => 'TimeOnPage', 'desc' => 'প্রতি ২০ সেকেন্ডে', 'icon' => '⏱️', 'color' => 'purple'],
    'CartUpdated'      => ['label' => 'CartUpdated', 'desc' => 'কার্ট/প্যাক এডিট', 'icon' => '🔄', 'color' => 'orange'],
    'InitiateCheckout' => ['label' => 'InitiateCheckout', 'desc' => 'চেকআউট ফর্ম ভিজিবল', 'icon' => '📝', 'color' => 'indigo'],
    'Purchase'         => ['label' => 'Purchase', 'desc' => 'অর্ডার ও থ্যাঙ্ক ইউ', 'icon' => '💰', 'color' => 'emerald'],
];
ob_start();
?>

<div class="max-w-7xl mx-auto space-y-6">
    <!-- Header -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="<?= $base ?>/admin/landing-pages" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-700 font-bold">←</a>
            <div>
                <h1 class="text-xl font-extrabold text-slate-900 flex items-center gap-2">
                    <span>📡 ফেসবুক পিক্সেল ও CAPI লাইভ ট্র্যাকিং মনিটর</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">প্রতিটি ল্যান্ডিং পেজের Browser Pixel + Server CAPI (Deduplicated Event ID) ইভেন্ট লাইভ যাচাই করুন</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="<?= $base ?>/admin/ecommerce-settings?tab=marketing" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                ⚙️ Pixel ও CAPI সেটিংস
            </a>
            <form method="POST" action="<?= $base ?>/admin/landing-pages/pixel-clear" onsubmit="return confirm('সব পিক্সেল লগ পরিষ্কার করবেন?');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                <?php if ($selectedLpId): ?><input type="hidden" name="lp_id" value="<?= (int)$selectedLpId ?>"><?php endif; ?>
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer">🗑️ লগ মুছুন</button>
            </form>
        </div>
    </div>

    <!-- Pixel Health Banner + 1-Click Test Event -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h2 class="text-sm font-extrabold text-slate-900">🔌 পিক্সেল কনফিগারেশন হেলথ</h2>
                <?php if (!empty($pixelConfig['pixel_id']) && $pixelConfig['has_capi_token']): ?>
                    <span class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">✅ Browser Pixel + Server CAPI সম্পূর্ণ প্রস্তুত</span>
                <?php elseif (!empty($pixelConfig['pixel_id'])): ?>
                    <span class="px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-extrabold">⚠️ Browser Pixel চালু, তবে CAPI Token সেট করুন</span>
                <?php else: ?>
                    <span class="px-3 py-1 rounded-full bg-rose-100 text-rose-700 text-xs font-extrabold">❌ Global Pixel ID সেট করা নেই</span>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-slate-500 font-semibold">Global Pixel ID</div>
                    <div class="font-mono font-extrabold text-slate-900 mt-1"><?= !empty($pixelConfig['pixel_id']) ? htmlspecialchars($pixelConfig['pixel_id']) : 'Not Set' ?></div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-slate-500 font-semibold">Conversions API (CAPI)</div>
                    <div class="font-extrabold mt-1 <?= $pixelConfig['has_capi_token'] ? 'text-emerald-700' : 'text-amber-700' ?>">
                        <?= $pixelConfig['has_capi_token'] ? '● Connected (Deduplicated)' : '○ Access Token Missing' ?>
                    </div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-slate-500 font-semibold">Test Event Code</div>
                    <div class="font-mono font-bold text-slate-800 mt-1"><?= !empty($pixelConfig['test_event_code']) ? htmlspecialchars($pixelConfig['test_event_code']) : 'Live Production Mode' ?></div>
                </div>
            </div>
        </div>

        <!-- 1-Click Test Event Sender -->
        <div class="bg-gradient-to-br from-indigo-50 to-white p-5 rounded-2xl border border-indigo-200 shadow-sm">
            <h2 class="text-sm font-extrabold text-indigo-950 mb-2">🧪 লাইভ CAPI টেস্ট ইভেন্ট পাঠান</h2>
            <p class="text-[11px] text-indigo-700 mb-3">Meta Events Manager-এ ডাটা পৌঁছাচ্ছে কিনা তা এখনই ১ ক্লিকে যাচাই করুন।</p>
            <form method="POST" action="<?= $base ?>/admin/landing-pages/pixel-test" class="space-y-2.5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                <div class="grid grid-cols-2 gap-2">
                    <select name="lp_id" class="px-2.5 py-2 rounded-xl border border-indigo-200 bg-white text-xs font-semibold">
                        <option value="">সব / গ্লোবাল</option>
                        <?php foreach ($pages as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (int)$selectedLpId === (int)$p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="event_name" class="px-2.5 py-2 rounded-xl border border-indigo-200 bg-white text-xs font-bold">
                        <?php foreach (array_keys($trackedEvents) as $evKey): ?>
                            <option value="<?= $evKey ?>"><?= $evKey ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-sm cursor-pointer">
                    🚀 টেস্ট ইভেন্ট ফায়ার করুন
                </button>
            </form>
        </div>
    </div>

    <!-- 8 Event Coverage Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
        <?php foreach ($trackedEvents as $evKey => $meta):
            $st = $stats[$evKey] ?? null;
            $cnt = (int)($st['total_count'] ?? 0);
            $ok  = (int)($st['capi_success'] ?? 0);
            $err = (int)($st['capi_error'] ?? 0);
            $last = $st['last_fired_at'] ?? null;
            $isActiveFilter = ($selectedEvent === $evKey);
        ?>
        <a href="<?= $base ?>/admin/landing-pages/pixel-logs?<?= http_build_query(array_filter(['lp_id' => $selectedLpId, 'event' => $isActiveFilter ? null : $evKey, 'days' => $days, 'per_page' => $perPage ?? 25])) ?>"
           class="block p-4 rounded-2xl bg-white border transition hover:shadow-md <?= $isActiveFilter ? 'border-indigo-500 ring-2 ring-indigo-100' : 'border-slate-200' ?>">
            <div class="flex items-center justify-between">
                <span class="text-lg"><?= $meta['icon'] ?></span>
                <?php if ($cnt > 0): ?>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $err > 0 && $ok === 0 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' ?>">
                        <?= $ok > 0 ? "CAPI OK ({$ok})" : ($err > 0 ? "Err ({$err})" : 'Logged') ?>
                    </span>
                <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-400 text-[10px] font-bold">অপেক্ষমাণ</span>
                <?php endif; ?>
            </div>
            <div class="mt-2">
                <div class="text-xs font-extrabold text-slate-900"><?= $meta['label'] ?></div>
                <div class="text-[11px] text-slate-500"><?= $meta['desc'] ?></div>
            </div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-slate-900"><?= number_format($cnt) ?></span>
                <span class="text-[10px] text-slate-400"><?= $last ? date('h:i A', strtotime($last)) : '—' ?></span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="<?= $base ?>/admin/landing-pages/pixel-logs" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex flex-wrap items-center gap-3">
        <select name="lp_id" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold bg-white">
            <option value="">সব ল্যান্ডিং পেজ</option>
            <?php foreach ($pages as $p): ?>
                <option value="<?= (int)$p['id'] ?>" <?= (int)$selectedLpId === (int)$p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['title']) ?> (/lp/<?= htmlspecialchars($p['slug']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <select name="event" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold bg-white">
            <option value="">সব ইভেন্ট</option>
            <?php foreach (array_keys($trackedEvents) as $evKey): ?>
                <option value="<?= $evKey ?>" <?= $selectedEvent === $evKey ? 'selected' : '' ?>><?= $evKey ?></option>
            <?php endforeach; ?>
        </select>
        <select name="days" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold bg-white">
            <option value="1" <?= $days === 1 ? 'selected' : '' ?>>গত ২৪ ঘণ্টা</option>
            <option value="7" <?= $days === 7 ? 'selected' : '' ?>>গত ৭ দিন</option>
            <option value="30" <?= $days === 30 ? 'selected' : '' ?>>গত ৩০ দিন</option>
        </select>
        <select name="per_page" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold bg-white" title="প্রতি পেজে কয়টি লগ দেখাবে">
            <?php foreach ([15, 25, 50, 100] as $optLimit): ?>
                <option value="<?= $optLimit ?>" <?= (int)($perPage ?? 25) === $optLimit ? 'selected' : '' ?>>প্রতি পেজে <?= $optLimit ?>টি লগ</option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold cursor-pointer">ফিল্টার করুন</button>
        <a href="<?= $base ?>/admin/landing-pages/pixel-logs" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-600 text-xs font-bold">রিসেট</a>
    </form>

    <!-- Live Event Log Table (Paginated) -->
    <?php
        $totalLogs   = (int)($totalLogs ?? count($logs));
        $perPage     = (int)($perPage ?? 25);
        $currentPage = (int)($currentPage ?? 1);
        $totalPages  = (int)($totalPages ?? 1);
        $offset      = (int)($offset ?? 0);
        $fromRow     = $totalLogs > 0 ? ($offset + 1) : 0;
        $toRow       = min($totalLogs, $offset + count($logs));

        $buildPageUrl = function (int $targetPage) use ($base, $selectedLpId, $selectedEvent, $days, $perPage) {
            return $base . '/admin/landing-pages/pixel-logs?' . http_build_query(array_filter([
                'lp_id'    => $selectedLpId,
                'event'    => $selectedEvent,
                'days'     => $days,
                'per_page' => $perPage,
                'page'     => $targetPage,
            ]));
        };
    ?>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-extrabold text-slate-800">
                📋 পিক্সেল ইভেন্ট লগ
                <span class="ml-1.5 text-xs font-bold text-slate-500">
                    (মোট <?= number_format($totalLogs) ?>টির মধ্যে <?= number_format($fromRow) ?>–<?= number_format($toRow) ?> দেখানো হচ্ছে • পেজ <?= $currentPage ?>/<?= $totalPages ?>)
                </span>
            </h3>
            <span class="text-[11px] text-slate-400">প্রতিটি ইভেন্টে ইউনিক Event ID থাকে (Deduplication)</span>
        </div>
        <?php if (empty($logs)): ?>
            <div class="p-10 text-center text-xs text-slate-500">
                এখনো কোনো পিক্সেল ইভেন্ট রেকর্ড হয়নি। যেকোনো ল্যান্ডিং পেজ ভিজিট করুন অথবা উপরের "টেস্ট ইভেন্ট ফায়ার করুন" বাটনে ক্লিক করুন।
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                            <th class="px-4 py-3">সময়</th>
                            <th class="px-4 py-3">ইভেন্ট</th>
                            <th class="px-4 py-3">পেজ / স্লাগ</th>
                            <th class="px-4 py-3">Event ID (Dedup)</th>
                            <th class="px-4 py-3">সোর্স ও CAPI স্ট্যাটাস</th>
                            <th class="px-4 py-3">ভ্যালু / ডিটেইলস</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($logs as $lg):
                            $cd = json_decode($lg['custom_data_json'] ?? '{}', true) ?: [];
                            $badgeClass = 'bg-slate-100 text-slate-700';
                            if ($lg['capi_status'] === 'success') $badgeClass = 'bg-emerald-100 text-emerald-800';
                            elseif ($lg['capi_status'] === 'error') $badgeClass = 'bg-rose-100 text-rose-700';
                            elseif ($lg['capi_status'] === 'skipped') $badgeClass = 'bg-amber-100 text-amber-800';
                        ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]">
                                <?= date('d M, h:i:s A', strtotime($lg['created_at'])) ?>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-lg font-extrabold <?= $lg['event_name'] === 'Purchase' ? 'bg-emerald-600 text-white' : 'bg-indigo-50 text-indigo-800' ?>">
                                    <?= htmlspecialchars($lg['event_name']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($lg['landing_page_title'] ?: ($lg['slug'] ?: 'Global')) ?></div>
                                <?php if (!empty($lg['slug'])): ?>
                                    <div class="text-[10px] text-slate-400 font-mono">/lp/<?= htmlspecialchars($lg['slug']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-600 max-w-[180px] truncate" title="<?= htmlspecialchars($lg['event_id']) ?>">
                                <?= htmlspecialchars($lg['event_id'] ?: '—') ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold"><?= htmlspecialchars($lg['source']) ?></span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-extrabold <?= $badgeClass ?>">
                                        <?= strtoupper(htmlspecialchars($lg['capi_status'])) ?><?= $lg['capi_http_code'] ? " ({$lg['capi_http_code']})" : '' ?>
                                    </span>
                                </div>
                                <?php if (!empty($lg['capi_message'])): ?>
                                    <div class="text-[10px] text-slate-500 mt-0.5 max-w-xs truncate" title="<?= htmlspecialchars($lg['capi_message']) ?>"><?= htmlspecialchars($lg['capi_message']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <?php if ((float)$lg['value_amount'] > 0): ?>
                                        <span class="font-extrabold text-emerald-700">৳<?= number_format((float)$lg['value_amount'], 0) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($lg['order_id'])): ?>
                                        <a href="<?= $base ?>/admin/orders/show?id=<?= (int)$lg['order_id'] ?>" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold underline">অর্ডার #<?= (int)$lg['order_id'] ?></a>
                                    <?php endif; ?>
                                    <?php if (isset($cd['scroll_percent'])): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold"><?= (int)$cd['scroll_percent'] ?>% স্ক্রল</span>
                                    <?php endif; ?>
                                    <?php if (isset($cd['seconds_on_page'])): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 font-bold"><?= (int)$cd['seconds_on_page'] ?> সেকেন্ড</span>
                                    <?php endif; ?>
                                    <?php if (!empty($cd['action'])): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 font-bold"><?= htmlspecialchars($cd['action']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <?php if ($totalPages > 1): ?>
            <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="text-slate-600 font-semibold">
                    দেখানো হচ্ছে <strong class="text-slate-900"><?= number_format($fromRow) ?>–<?= number_format($toRow) ?></strong> / মোট <strong class="text-slate-900"><?= number_format($totalLogs) ?></strong> টি ইভেন্ট
                </div>
                <div class="flex items-center gap-1.5 flex-wrap">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= htmlspecialchars($buildPageUrl($currentPage - 1)) ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">← পূর্ববর্তী</a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-400 font-bold cursor-not-allowed">← পূর্ববর্তী</span>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage   = min($totalPages, $currentPage + 2);
                    if ($startPage > 1) {
                        echo '<a href="' . htmlspecialchars($buildPageUrl(1)) . '" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">1</a>';
                        if ($startPage > 2) echo '<span class="px-1.5 text-slate-400">…</span>';
                    }
                    for ($pg = $startPage; $pg <= $endPage; $pg++) {
                        if ($pg === $currentPage) {
                            echo '<span class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-extrabold shadow-xs">' . $pg . '</span>';
                        } else {
                            echo '<a href="' . htmlspecialchars($buildPageUrl($pg)) . '" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">' . $pg . '</a>';
                        }
                    }
                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) echo '<span class="px-1.5 text-slate-400">…</span>';
                        echo '<a href="' . htmlspecialchars($buildPageUrl($totalPages)) . '" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">' . $totalPages . '</a>';
                    }
                    ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= htmlspecialchars($buildPageUrl($currentPage + 1)) ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">পরবর্তী →</a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-400 font-bold cursor-not-allowed">পরবর্তী →</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/admin.php';
?>
