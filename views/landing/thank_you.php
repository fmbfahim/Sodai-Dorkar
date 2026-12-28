<?php
$base = $base ?? ((strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '');
$imgUrl = function ($path) use ($base) {
    if (empty($path)) return '';
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) return $path;
    $clean = preg_replace('#^/sodai-dorkar/public/#', '/', $path);
    return $base . '/' . ltrim($clean, '/');
};
$bnDigits = function ($num) {
    return strtr((string)$num, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);
};

$thankTitle = !empty($page['thank_you_title']) ? $page['thank_you_title'] : 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!';
$thankMsg   = !empty($page['thank_you_message']) ? $page['thank_you_message'] : 'আমাদের প্রতিনিধি খুব শীঘ্রই আপনার মোবাইল নম্বরে কল করে অর্ডার ও ডেলিভারি নিশ্চিত করবেন।';
$hotline    = $page['hotline_phone'] ?? '';
$orderId    = (int)$order['id'];
$deliveryCharge = (float)($order['delivery_charge'] ?? 0);
$totalAmount    = (float)($order['total_amount'] ?? 0);
$subtotal       = max(0, $totalAmount - $deliveryCharge);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অর্ডার কনফার্ম #<?= $orderId ?> | <?= htmlspecialchars($siteName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>/css/output.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/css/output.css') ?: time() ?>">
    <style>
        body { font-family: 'Hind Siliguri', system-ui, -apple-system, sans-serif; }
    </style>

    <?php if (!empty($activePixelId)): ?>
    <!-- Meta Pixel Code (Official Base) -->
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '<?= htmlspecialchars($activePixelId, ENT_QUOTES) ?>');
    fbq('track', 'PageView');
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=<?= htmlspecialchars($activePixelId, ENT_QUOTES) ?>&ev=PageView&noscript=1" alt=""></noscript>
    <?php endif; ?>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">

    <!-- Top Brand Header -->
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-2xl mx-auto px-4 py-3 flex items-center justify-between">
            <a href="<?= $base ?>/" class="flex items-center gap-2">
                <?php if (!empty($siteLogo)): ?>
                    <img src="<?= htmlspecialchars($imgUrl($siteLogo)) ?>" class="h-8 w-auto object-contain" alt="<?= htmlspecialchars($siteName) ?>">
                <?php else: ?>
                    <span class="w-8 h-8 rounded-xl bg-emerald-700 text-white flex items-center justify-center font-black">🛒</span>
                    <span class="font-extrabold text-base text-slate-900"><?= htmlspecialchars($siteName) ?></span>
                <?php endif; ?>
            </a>
            <?php if ($hotline): ?>
                <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $hotline)) ?>" class="px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-extrabold">
                    📞 <?= htmlspecialchars($hotline) ?>
                </a>
            <?php endif; ?>
        </div>
    </header>

    <main class="flex-1 max-w-2xl w-full mx-auto px-4 py-6 sm:py-10 space-y-5">
        <!-- Success Confirmation Card -->
        <div class="bg-white rounded-3xl border border-emerald-200 shadow-lg overflow-hidden">
            <div class="bg-gradient-to-br from-emerald-700 to-emerald-600 text-white px-6 py-8 text-center space-y-3">
                <div class="w-16 h-16 mx-auto rounded-full bg-white text-emerald-700 flex items-center justify-center text-3xl font-black shadow-lg">✓</div>
                <div class="inline-block px-3 py-1 rounded-full bg-white/15 text-emerald-50 text-xs font-extrabold tracking-wide">
                    অর্ডার নম্বর: #<?= $bnDigits($orderId) ?>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold leading-snug"><?= htmlspecialchars($thankTitle) ?></h1>
                <p class="text-xs sm:text-sm text-emerald-50/95 max-w-md mx-auto leading-relaxed"><?= nl2br(htmlspecialchars($thankMsg)) ?></p>
            </div>

            <!-- Customer & Delivery Details -->
            <div class="p-5 sm:p-6 space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="text-slate-500 font-bold">কাস্টমার তথ্য</div>
                        <div class="text-sm font-extrabold text-slate-900"><?= htmlspecialchars($order['customer_name'] ?? '') ?></div>
                        <div class="font-mono font-bold text-emerald-700"><?= htmlspecialchars($order['contact_number'] ?: ($order['customer_phone'] ?? '')) ?></div>
                    </div>
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="text-slate-500 font-bold">ডেলিভারি ঠিকানা ও পেমেন্ট</div>
                        <div class="font-bold text-slate-800 leading-snug"><?= htmlspecialchars($order['delivery_address'] ?? '') ?></div>
                        <div class="inline-block mt-1 px-2 py-0.5 rounded bg-amber-100 text-amber-900 text-[10px] font-extrabold">💵 ক্যাশ অন ডেলিভারি</div>
                    </div>
                </div>

                <!-- Ordered Items Breakdown -->
                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                    <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 text-xs font-extrabold text-slate-700">
                        📦 অর্ডারকৃত পণ্যের তালিকা
                    </div>
                    <div class="divide-y divide-slate-100 px-4">
                        <?php foreach ($items as $it):
                            $lineTotal = (float)$it['price'] * (float)$it['quantity'];
                        ?>
                        <div class="py-3 flex items-center justify-between gap-3 text-xs sm:text-sm">
                            <div class="min-w-0">
                                <div class="font-bold text-slate-900"><?= htmlspecialchars($it['unit_title'] ?: ($it['product_name'] ?? 'পণ্য')) ?></div>
                                <div class="text-[11px] text-slate-500">পরিমাণ: <?= $bnDigits((int)$it['quantity']) ?> × ৳<?= $bnDigits(number_format((float)$it['price'], 0)) ?></div>
                            </div>
                            <div class="font-extrabold text-slate-900 shrink-0">৳<?= $bnDigits(number_format($lineTotal, 0)) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="bg-slate-50 px-4 py-3 border-t border-slate-200 space-y-1.5 text-xs sm:text-sm">
                        <div class="flex justify-between">
                            <span class="text-slate-600">সাবটোটাল</span>
                            <span class="font-bold text-slate-900">৳<?= $bnDigits(number_format($subtotal, 0)) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-600">ডেলিভারি চার্জ</span>
                            <span class="font-bold <?= $deliveryCharge == 0 ? 'text-emerald-700' : 'text-slate-900' ?>">
                                <?= $deliveryCharge == 0 ? 'ফ্রি 🎉' : ('৳' . $bnDigits(number_format($deliveryCharge, 0))) ?>
                            </span>
                        </div>
                        <div class="flex justify-between pt-2 border-t border-slate-200 text-base font-black text-slate-900">
                            <span>সর্বমোট পরিশোধযোগ্য</span>
                            <span class="text-emerald-700">৳<?= $bnDigits(number_format($totalAmount, 0)) ?></span>
                        </div>
                    </div>
                </div>

                <!-- Action Links -->
                <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-1">
                    <a href="<?= $base ?>/" class="w-full sm:w-auto px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-extrabold text-center shadow-sm">
                        🛒 আরও বাজার করুন
                    </a>
                    <?php if (!empty($page['slug'])): ?>
                        <a href="<?= $base ?>/lp/<?= rawurlencode($page['slug']) ?>" class="w-full sm:w-auto px-5 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold text-center">
                            ← অফার পেজে ফিরে যান
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Deduplicated Meta Pixel Purchase Event (Browser + Matches Server CAPI Event ID!) -->
    <script>
    (function() {
        const ORDER_ID = <?= $orderId ?>;
        const LP_ID    = <?= !empty($page['id']) ? (int)$page['id'] : 'null' ?>;
        const LP_SLUG  = <?= json_encode($page['slug'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        const BASE     = <?= json_encode($base) ?>;
        const EVENT_ID = <?= json_encode($purchaseEventId) ?>;
        const PIXEL_ID = <?= json_encode($activePixelId ?: '') ?>;
        const PAYLOAD  = <?= json_encode($purchasePayload, JSON_UNESCAPED_UNICODE) ?>;

        // Guard against page reload double-counting Purchase in Meta Events Manager
        const storageKey = 'lp_px_purchased_' + ORDER_ID;
        try {
            if (sessionStorage.getItem(storageKey)) {
                return;
            }
            sessionStorage.setItem(storageKey, '1');
        } catch (e) {}

        // 1. Fire Meta Browser Pixel Purchase with the EXACT SAME eventID as Server CAPI
        if (typeof window.fbq === 'function' && PIXEL_ID) {
            try {
                fbq('track', 'Purchase', PAYLOAD, { eventID: EVENT_ID });
            } catch (e) {}
        }

        // 2. Confirm browser-side Purchase firing in Admin Pixel Monitor (browser_only=true so CAPI doesn't double-send)
        try {
            const body = JSON.stringify({
                landing_page_id: LP_ID,
                slug: LP_SLUG,
                event_name: 'Purchase',
                event_id: EVENT_ID,
                order_id: ORDER_ID,
                custom_data: PAYLOAD,
                source_url: window.location.href,
                browser_only: true
            });
            const endpoint = BASE + '/api/lp/pixel-track';
            if (navigator.sendBeacon) {
                navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }));
            } else {
                fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, keepalive: true }).catch(() => {});
            }
        } catch (e) {}
    })();
    </script>
</body>
</html>
