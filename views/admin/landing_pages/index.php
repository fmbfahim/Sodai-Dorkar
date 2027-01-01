<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$siteOrigin = $protocol . '://' . $host . $base;

$totalPages  = count($pages);
$totalViews  = 0;
$totalOrders = 0;
foreach ($pages as $p) {
    $totalViews  += (int)($p['views_count'] ?? 0);
    $totalOrders += (int)($p['orders_count'] ?? 0);
}
$convRate = $totalViews > 0 ? round(($totalOrders / $totalViews) * 100, 1) : 0;
$totalPixelEvents7d = 0;
foreach ($pixelStats as $st) {
    $totalPixelEvents7d += (int)($st['total_count'] ?? 0);
}
ob_start();
?>

<div class="max-w-7xl mx-auto space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-xl">🚀</span>
                <div>
                    <h1 class="text-xl font-extrabold text-slate-900">ল্যান্ডিং পেজ বিল্ডার (FB Sales Funnel)</h1>
                    <p class="text-xs text-slate-500 mt-0.5">ফেসবুক অ্যাডের জন্য ওয়ান-পেজ চেকআউট ল্যান্ডিং পেজ তৈরি ও ম্যানেজ করুন — লগইন ছাড়াই অর্ডার!</p>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= $base ?>/admin/landing-pages/callbacks" class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 text-xs font-bold transition">
                <span>📞 কলব্যাক / রি-অর্ডার</span>
                <?php if (!empty($pendingCallbacks)): ?>
                    <span class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black"><?= (int)$pendingCallbacks ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= $base ?>/admin/landing-pages/pixel-logs" class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 text-xs font-bold transition">
                <span class="w-2 h-2 rounded-full <?= !empty($pixelInfo['pixel_id']) ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500' ?>"></span>
                <span>পিক্সেল মনিটর (<?= $totalPixelEvents7d ?>)</span>
            </a>
            <form method="POST" action="<?= $base ?>/admin/landing-pages/create-demo" class="inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 text-xs font-bold transition cursor-pointer">
                    <span>🌴</span>
                    <span>খেজুরের রস ডেমো তৈরি করুন</span>
                </button>
            </form>
            <a href="<?= $base ?>/admin/landing-pages/create" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition">
                <ion-icon name="add-circle-outline" class="text-base"></ion-icon>
                <span>নতুন ল্যান্ডিং পেজ</span>
            </a>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">মোট ল্যান্ডিং পেজ</p>
            <p class="text-2xl font-black text-slate-900 mt-1"><?= $totalPages ?></p>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">মোট ভিজিটর ভিউ</p>
            <p class="text-2xl font-black text-blue-600 mt-1"><?= number_format($totalViews) ?></p>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">মোট অর্ডার (কনভার্শন)</p>
            <p class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($totalOrders) ?> <span class="text-xs font-bold text-slate-400">(<?= $convRate ?>%)</span></p>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">Meta Pixel & CAPI স্ট্যাটাস</p>
            <div class="mt-1.5 flex items-center gap-2 flex-wrap">
                <?php if (!empty($pixelInfo['pixel_id'])): ?>
                    <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[11px] font-bold">Pixel: <?= htmlspecialchars($pixelInfo['pixel_id']) ?></span>
                    <span class="px-2 py-0.5 rounded-md <?= $pixelInfo['has_capi_token'] ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800' ?> text-[11px] font-bold">
                        <?= $pixelInfo['has_capi_token'] ? 'CAPI Active' : 'CAPI Token নেই' ?>
                    </span>
                <?php else: ?>
                    <a href="<?= $base ?>/admin/ecommerce-settings?tab=marketing" class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold hover:bg-amber-200">
                        ⚠️ Pixel সেটআপ করুন →
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Landing Pages Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <?php if (empty($pages)): ?>
            <div class="p-12 text-center">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl mb-3">🚀</div>
                <h3 class="text-base font-bold text-slate-800">এখনো কোনো ল্যান্ডিং পেজ তৈরি করা হয়নি</h3>
                <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">ফেসবুক অ্যাড ক্যাম্পেইনের জন্য ১-পেজ চেকআউট ল্যান্ডিং পেজ তৈরি করুন অথবা ১ ক্লিকে "খেজুরের রস ডেমো" তৈরি করে টেস্ট করুন।</p>
                <div class="mt-5 flex items-center justify-center gap-3 flex-wrap">
                    <form method="POST" action="<?= $base ?>/admin/landing-pages/create-demo">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm cursor-pointer">
                            🌴 খেজুরের রস ডেমো পেজ তৈরি করুন
                        </button>
                    </form>
                    <a href="<?= $base ?>/admin/landing-pages/create" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm">
                        + নতুন পেজ বানান
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-5 py-3.5">ক্যাম্পেইন ও লিংক</th>
                            <th class="px-4 py-3.5">ভেরিয়েন্ট ও মোড</th>
                            <th class="px-4 py-3.5 text-center">ভিউ / অর্ডার</th>
                            <th class="px-4 py-3.5 text-center">স্ট্যাটাস</th>
                            <th class="px-5 py-3.5 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <?php foreach ($pages as $lp):
                            $lpUrl = $siteOrigin . '/lp/' . $lp['slug'];
                            $thumb = !empty($lp['hero_images'][0]) ? $lp['hero_images'][0] : ($lp['product_image'] ?? '');
                            $vCount = count($lp['variants'] ?? []);
                            $views = (int)($lp['views_count'] ?? 0);
                            $orders = (int)($lp['orders_count'] ?? 0);
                            $cr = $views > 0 ? round(($orders / $views) * 100, 1) : 0;
                        ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <?php if ($thumb): ?>
                                        <img src="<?= htmlspecialchars(strpos($thumb, 'http') === 0 ? $thumb : ($base . '/' . ltrim(preg_replace('#^/sodai-dorkar/public/#', '/', $thumb), '/'))) ?>" class="w-12 h-12 rounded-xl object-cover border border-slate-200 shrink-0" alt="">
                                    <?php else: ?>
                                        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-xl shrink-0 border border-emerald-100">🌴</div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <a href="<?= $base ?>/admin/landing-pages/edit?id=<?= (int)$lp['id'] ?>" class="font-bold text-slate-900 hover:text-emerald-700 block truncate max-w-xs">
                                            <?= htmlspecialchars($lp['title']) ?>
                                        </a>
                                        <div class="flex items-center gap-2 mt-1 flex-wrap">
                                            <code class="text-[11px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-mono">/lp/<?= htmlspecialchars($lp['slug']) ?></code>
                                            <button type="button" onclick="copyLpLink('<?= htmlspecialchars($lpUrl, ENT_QUOTES) ?>', this)" class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer">
                                                📋 লিংক কপি
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="text-xs font-bold text-slate-800"><?= $vCount ?>টি প্যাকেজ ভেরিয়েন্ট</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    <?= ($lp['selection_mode'] ?? 'single') === 'multi' ? '☑️ মাল্টি-সিলেক্ট' : '🔘 সিঙ্গেল রেডিও' ?>
                                    • <?= count($lp['cross_sells'] ?? []) ?>টি ক্রস-সেল
                                    • <?= count($lp['reviews'] ?? []) ?>টি রিভিউ
                                </div>
                            </td>
                            <td class="px-4 py-4 text-center">
                                <div class="text-xs font-extrabold text-slate-800"><?= number_format($views) ?> ভিউ / <span class="text-emerald-600"><?= number_format($orders) ?> অর্ডার</span></div>
                                <div class="text-[11px] text-slate-400">কনভার্শন: <?= $cr ?>%</div>
                            </td>
                            <td class="px-4 py-4 text-center">
                                <form method="POST" action="<?= $base ?>/admin/landing-pages/toggle" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$lp['id'] ?>">
                                    <button type="submit" class="px-2.5 py-1 rounded-full text-[11px] font-bold cursor-pointer <?= !empty($lp['is_active']) ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-200 text-slate-600 hover:bg-slate-300' ?>">
                                        <?= !empty($lp['is_active']) ? '● লাইভ' : '○ ড্রাফট' ?>
                                    </button>
                                </form>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex items-center gap-1.5 flex-wrap justify-end">
                                    <a href="<?= $base ?>/lp/<?= rawurlencode($lp['slug']) ?>" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 text-xs font-bold" title="প্রিভিউ দেখুন">
                                        👁️ দেখুন
                                    </a>
                                    <a href="<?= $base ?>/admin/landing-pages/pixel-logs?lp_id=<?= (int)$lp['id'] ?>" class="px-2.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-bold" title="পিক্সেল লগ">
                                        📊 পিক্সেল
                                    </a>
                                    <a href="<?= $base ?>/admin/landing-pages/edit?id=<?= (int)$lp['id'] ?>" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 text-xs font-bold">
                                        ✏️ এডিট
                                    </a>
                                    <form method="POST" action="<?= $base ?>/admin/landing-pages/duplicate" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$lp['id'] ?>">
                                        <button type="submit" class="px-2 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 text-xs font-bold cursor-pointer" title="কপি করুন">📑</button>
                                    </form>
                                    <form method="POST" action="<?= $base ?>/admin/landing-pages/delete" class="inline" onsubmit="return confirm('আপনি কি নিশ্চিত এই ল্যান্ডিং পেজটি মুছে ফেলতে চান?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$lp['id'] ?>">
                                        <button type="submit" class="px-2 py-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 text-xs font-bold cursor-pointer" title="ডিলিট">🗑️</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function copyLpLink(url, btn) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            const orig = btn.innerText;
            btn.innerText = '✅ কপি হয়েছে!';
            setTimeout(() => { btn.innerText = orig; }, 1800);
        });
    } else {
        prompt('ল্যান্ডিং পেজ লিংক কপি করুন:', url);
    }
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/admin.php';
?>
