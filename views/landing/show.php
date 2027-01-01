<?php
$base = $base ?? ((strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '');
$imgUrl = function ($path) use ($base) {
    if (empty($path)) return '';
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) return $path;
    $clean = preg_replace('#^/sodai-dorkar/public/#', '/', $path);
    return $base . '/' . ltrim($clean, '/');
};

$heroImages = $page['hero_images'] ?? [];
if (empty($heroImages) && !empty($page['product_image'])) {
    $heroImages = [$page['product_image']];
}
$heroVideoUrl = trim((string)($page['hero_video_url'] ?? ''));
$heroYoutubeId = \Models\LandingPage::extractYoutubeId($heroVideoUrl);
$heroVideoThumb = !empty($page['hero_video_thumbnail'])
    ? $imgUrl($page['hero_video_thumbnail'])
    : ($heroYoutubeId ? "https://img.youtube.com/vi/{$heroYoutubeId}/hqdefault.jpg" : (!empty($heroImages[0]) ? $imgUrl($heroImages[0]) : ''));

// Build unified gallery slides: video first or images first (if both exist, put primary image first + video slide right next to it + rest of images)
$mediaSlides = [];
if (!empty($heroImages)) {
    foreach ($heroImages as $idx => $im) {
        $mediaSlides[] = [
            'type' => 'image',
            'src'  => $imgUrl($im),
            'thumb'=> $imgUrl($im),
        ];
        // Insert video right after the first hero image so user sees both hero photo & video badge immediately
        if ($idx === 0 && $heroVideoUrl !== '') {
            $mediaSlides[] = [
                'type'       => $heroYoutubeId ? 'youtube' : 'video',
                'src'        => $heroVideoUrl,
                'youtube_id' => $heroYoutubeId,
                'thumb'      => $heroVideoThumb,
            ];
        }
    }
} elseif ($heroVideoUrl !== '') {
    $mediaSlides[] = [
        'type'       => $heroYoutubeId ? 'youtube' : 'video',
        'src'        => $heroVideoUrl,
        'youtube_id' => $heroYoutubeId,
        'thumb'      => $heroVideoThumb,
    ];
}

$variants   = $page['variants'] ?? [];
$crossSells = $page['cross_sells'] ?? [];
$benefits   = $page['benefits'] ?? [];
$reviews    = $page['reviews'] ?? [];
$selectionMode = ($page['selection_mode'] ?? 'single') === 'multi' ? 'multi' : 'single';

// Determine default selected variant index
$defaultVariantIdx = 0;
foreach ($variants as $i => $v) {
    if (!empty($v['is_default'])) {
        $defaultVariantIdx = $i;
        break;
    }
}
$defaultVariant = $variants[$defaultVariantIdx] ?? null;
$defaultPrice   = $defaultVariant ? (float)$defaultVariant['price'] : (float)($page['product_sell_price'] ?? 0);

$lpError = $_SESSION['lp_error'] ?? null;
unset($_SESSION['lp_error']);

$lpCallbackSuccess = $_SESSION['lp_callback_success'] ?? null;
$lpCallbackError   = $_SESSION['lp_callback_error'] ?? null;
unset($_SESSION['lp_callback_success'], $_SESSION['lp_callback_error']);

// Detect 24h/48h duplicate-order block (either from server-side phone check OR this device's recent order cookie for THIS landing page)
$dupBlock = null;
if (!empty($_SESSION['lp_duplicate_block']) && (int)($_SESSION['lp_duplicate_block']['landing_page_id'] ?? 0) === (int)$page['id']) {
    $dupBlock = $_SESSION['lp_duplicate_block'];
    unset($_SESSION['lp_duplicate_block']);
} elseif (((int)($page['duplicate_block_hours'] ?? 48)) > 0 && !empty($_COOKIE['lp_ord_' . (int)$page['id']])) {
    $cData = json_decode((string)$_COOKIE['lp_ord_' . (int)$page['id']], true);
    if (is_array($cData) && !empty($cData['order_id'])) {
        $dupBlock = [
            'landing_page_id'  => (int)$page['id'],
            'slug'             => $page['slug'],
            'order_id'         => (int)$cData['order_id'],
            'ordered_at'       => $cData['ordered_at'] ?? '',
            'hours'            => (int)($page['duplicate_block_hours'] ?? 48),
            'customer_name'    => $cData['name'] ?? '',
            'customer_phone'   => $cData['phone'] ?? '',
            'customer_address' => '',
            'from_cookie'      => true,
        ];
    }
}

$supportPhoneRaw = trim((string)($page['hotline_phone'] ?? ''));
if ($supportPhoneRaw === '') {
    try {
        $supportPhoneRaw = \Models\Setting::get('store_phone') ?: \Models\Setting::get('contact_phone') ?: '';
    } catch (\Throwable $e) {}
}
$whatsappRaw = trim((string)($page['whatsapp_phone'] ?? '')) ?: $supportPhoneRaw;
$telHref = $supportPhoneRaw !== '' ? ('tel:' . preg_replace('/[^0-9+]/', '', $supportPhoneRaw)) : '';
$waDigits = preg_replace('/[^0-9]/', '', $whatsappRaw);
if (strlen($waDigits) === 11 && str_starts_with($waDigits, '01')) {
    $waDigits = '88' . $waDigits;
}
$waHref = $waDigits !== '' ? ('https://wa.me/' . $waDigits . '?text=' . rawurlencode('আসসালামু আলাইকুম, ' . ($page['title'] ?? 'অর্ডার') . ' সম্পর্কে কথা বলতে চাই।')) : '';

$bnDigits = function ($num) {
    return strtr((string)$num, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);
};
?>
<!DOCTYPE html>
<html lang="bn" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title><?= htmlspecialchars($page['hero_headline']) ?> | <?= htmlspecialchars($siteName) ?></title>
    <meta name="description" content="<?= htmlspecialchars($page['hero_subheadline'] ?: $page['hero_headline']) ?>">
    <?php if (!empty($heroImages[0])): ?>
        <meta property="og:image" content="<?= htmlspecialchars($imgUrl($heroImages[0])) ?>">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>/css/output.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/css/output.css') ?: time() ?>">
    <style>
        body { font-family: 'Hind Siliguri', system-ui, -apple-system, sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .variant-card-active { border-color: #059669 !important; background-color: #ecfdf5 !important; box-shadow: 0 6px 18px -6px rgba(5, 150, 105, 0.28); }
        .zone-card-active { border-color: #059669 !important; background-color: #ecfdf5 !important; }
        .addon-card-active { border-color: #d97706 !important; background-color: #fffbeb !important; }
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
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=<?= htmlspecialchars($activePixelId, ENT_QUOTES) ?>&ev=PageView&noscript=1" alt=""></noscript>
    <?php endif; ?>
</head>
<body class="bg-slate-50 text-slate-900 antialiased pb-24 sm:pb-12">

    <?php if (!empty($isAdminPreview) && empty($page['is_active'])): ?>
        <div class="bg-amber-500 text-slate-950 text-center text-xs font-extrabold py-1.5 px-3">
            ⚠️ ড্রাফট প্রিভিউ মোড — শুধুমাত্র অ্যাডমিন দেখতে পাচ্ছেন। লাইভ করতে অ্যাডমিন প্যানেল থেকে Active করুন।
        </div>
    <?php endif; ?>

    <!-- 1. Slim Single-Line Urgency Bar -->
    <?php if (!empty($page['urgency_text']) || (int)($page['countdown_hours'] ?? 0) > 0): ?>
    <div class="bg-slate-950 text-white py-2 px-3">
        <div class="max-w-3xl mx-auto flex items-center justify-center gap-2.5 text-xs sm:text-sm font-bold flex-wrap text-center">
            <?php if (!empty($page['urgency_text'])): ?>
                <span class="text-amber-300"><?= htmlspecialchars($page['urgency_text']) ?></span>
            <?php endif; ?>
            <?php if ((int)($page['countdown_hours'] ?? 0) > 0): ?>
                <span id="lp-countdown" class="px-2 py-0.5 rounded-md bg-amber-400 text-slate-950 font-mono text-xs font-black tracking-wider">04:00:00</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- 2. Compact Sticky Brand Header -->
    <header class="bg-white/95 backdrop-blur border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-3xl mx-auto px-3.5 py-2.5 flex items-center justify-between gap-2">
            <a href="<?= $base ?>/" class="flex items-center gap-2 min-w-0">
                <?php if (!empty($siteLogo)): ?>
                    <img src="<?= htmlspecialchars($imgUrl($siteLogo)) ?>" alt="<?= htmlspecialchars($siteName) ?>" class="h-8 w-auto max-w-[130px] object-contain">
                <?php else: ?>
                    <span class="w-8 h-8 rounded-xl bg-emerald-700 text-white flex items-center justify-center text-base font-black shrink-0">🛒</span>
                    <span class="font-extrabold text-base text-slate-900 truncate"><?= htmlspecialchars($siteName) ?></span>
                <?php endif; ?>
            </a>
            <?php if (!empty($page['hotline_phone'])): ?>
                <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $page['hotline_phone'])) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-extrabold hover:bg-emerald-100 shrink-0">
                    <span>📞</span>
                    <span><?= htmlspecialchars($page['hotline_phone']) ?></span>
                </a>
            <?php endif; ?>
        </div>
    </header>

    <main class="max-w-3xl mx-auto px-3 sm:px-4 pt-4 space-y-5">

        <!-- 3. Visual-First Hero Card (Images + Video Gallery + Compact Copy + Direct CTA) -->
        <section class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <!-- Media Stage (1:1 Square — Zero Cropping + Auto 3s Slideshow) -->
            <div class="bg-slate-50/70 flex justify-center border-b border-slate-100">
                <div id="hero-media-wrapper" class="relative w-full max-w-[540px] aspect-square bg-white overflow-hidden">
                    <!-- Badges -->
                    <div class="absolute top-3 left-3 z-10 flex items-center gap-1.5 flex-wrap pointer-events-none">
                        <?php if (!empty($page['hero_badge_left'])): ?>
                            <span class="px-2.5 py-1 rounded-full bg-emerald-600/95 text-white text-[11px] font-extrabold shadow-sm"><?= htmlspecialchars($page['hero_badge_left']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($page['hero_badge_right'])): ?>
                            <span class="px-2.5 py-1 rounded-full bg-rose-600/95 text-white text-[11px] font-extrabold shadow-sm"><?= htmlspecialchars($page['hero_badge_right']) ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Slide Counter Badge (when 2+ slides) -->
                    <?php if (count($mediaSlides) > 1): ?>
                        <div id="hero-slide-counter" class="absolute top-3 right-3 z-10 px-2.5 py-1 rounded-full bg-slate-950/65 text-white text-[11px] font-bold backdrop-blur-xs pointer-events-none">
                            ১ / <?= $bnDigits(count($mediaSlides)) ?>
                        </div>
                        <button type="button" onclick="prevHeroSlide()" aria-label="Previous" class="absolute left-2.5 top-1/2 -translate-y-1/2 z-10 w-9 h-9 rounded-full bg-white/85 hover:bg-white text-slate-800 shadow-md flex items-center justify-center text-lg font-black transition cursor-pointer">‹</button>
                        <button type="button" onclick="nextHeroSlide(true)" aria-label="Next" class="absolute right-2.5 top-1/2 -translate-y-1/2 z-10 w-9 h-9 rounded-full bg-white/85 hover:bg-white text-slate-800 shadow-md flex items-center justify-center text-lg font-black transition cursor-pointer">›</button>
                    <?php endif; ?>

                    <!-- Active Slide Viewport -->
                    <div id="hero-media-stage" class="w-full h-full flex items-center justify-center relative transition-opacity duration-300">
                        <?php if (!empty($mediaSlides)):
                            $first = $mediaSlides[0];
                        ?>
                            <?php if ($first['type'] === 'image'): ?>
                                <img src="<?= htmlspecialchars($first['src']) ?>" alt="<?= htmlspecialchars($page['hero_headline']) ?>" onclick="openLightbox(this.src)" class="w-full h-full object-contain bg-white cursor-zoom-in">
                            <?php else: ?>
                                <div class="w-full h-full relative cursor-pointer group" onclick="playHeroVideo(0)">
                                    <?php if (!empty($first['thumb'])): ?>
                                        <img src="<?= htmlspecialchars($first['thumb']) ?>" class="w-full h-full object-cover opacity-95 group-hover:scale-105 transition duration-300" alt="Video Thumbnail">
                                    <?php else: ?>
                                        <div class="w-full h-full bg-gradient-to-br from-emerald-900 to-slate-900"></div>
                                    <?php endif; ?>
                                    <div class="absolute inset-0 bg-black/30 flex flex-col items-center justify-center gap-2">
                                        <div class="w-16 h-16 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-2xl ring-4 ring-white/30 group-hover:scale-110 transition">
                                            <svg class="w-7 h-7 ml-1" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                        </div>
                                        <span class="px-3 py-1 rounded-full bg-black/70 text-white text-xs font-bold">ভিডিও দেখতে ক্লিক করুন</span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="w-full h-full bg-gradient-to-br from-emerald-800 to-emerald-950 flex flex-col items-center justify-center text-white p-6 text-center">
                                <span class="text-5xl mb-2">🌴</span>
                                <p class="text-sm font-bold opacity-90"><?= htmlspecialchars($page['hero_headline']) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Floating "Watch Video" shortcut pill when hero starts on an image AND video also exists -->
                    <?php if (!empty($heroImages) && $heroVideoUrl !== ''): ?>
                        <button type="button" onclick="openVideoModal(<?= htmlspecialchars(json_encode($heroVideoUrl), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($heroYoutubeId), ENT_QUOTES) ?>)" class="absolute bottom-3 right-3 z-10 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-slate-950/85 hover:bg-rose-600 text-white text-xs font-extrabold shadow-lg backdrop-blur transition cursor-pointer">
                            <span class="w-5 h-5 rounded-full bg-rose-600 flex items-center justify-center text-[10px]">▶</span>
                            <span>ভিডিও দেখুন</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Multi-Image & Video Thumbnail Switcher Strip (shown when 2+ media items exist) -->
            <?php if (count($mediaSlides) > 1): ?>
            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center justify-center gap-2 overflow-x-auto no-scrollbar">
                <?php foreach ($mediaSlides as $mIdx => $sl): ?>
                    <button type="button" onclick="selectHeroSlide(<?= $mIdx ?>, true)" data-slide-btn="<?= $mIdx ?>" class="hero-thumb-btn relative w-14 h-14 rounded-xl overflow-hidden border-2 shrink-0 transition cursor-pointer <?= $mIdx === 0 ? 'border-emerald-600 ring-2 ring-emerald-200' : 'border-slate-200 opacity-80 hover:opacity-100' ?>">
                        <?php if (!empty($sl['thumb'])): ?>
                            <img src="<?= htmlspecialchars($sl['thumb']) ?>" class="w-full h-full object-cover" alt="">
                        <?php else: ?>
                            <div class="w-full h-full bg-slate-800 flex items-center justify-center text-white text-xs">🎬</div>
                        <?php endif; ?>
                        <?php if ($sl['type'] !== 'image'): ?>
                            <span class="absolute inset-0 bg-black/35 flex items-center justify-center">
                                <span class="w-6 h-6 rounded-full bg-rose-600 text-white flex items-center justify-center text-[10px] shadow">▶</span>
                            </span>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Compact Copy & Instant Order Button -->
            <div class="p-4 sm:p-6 text-center space-y-3">
                <?php if (!empty($page['badge_text'])): ?>
                    <div class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold">
                        <?= htmlspecialchars($page['badge_text']) ?>
                    </div>
                <?php endif; ?>

                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 leading-tight">
                    <?= htmlspecialchars($page['hero_headline']) ?>
                </h1>

                <?php if (!empty($page['hero_subheadline'])): ?>
                    <p class="text-sm text-slate-600 max-w-xl mx-auto leading-relaxed">
                        <?= nl2br(htmlspecialchars($page['hero_subheadline'])) ?>
                    </p>
                <?php endif; ?>

                <div class="pt-1">
                    <a href="#order-section" class="inline-flex items-center justify-center gap-2 w-full sm:w-auto sm:min-w-[300px] px-6 py-3.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white text-base font-extrabold shadow-lg shadow-emerald-600/25 transition">
                        <span><?= htmlspecialchars($page['cta_text'] ?: 'এখনই অর্ডার করুন') ?></span>
                        <span>—</span>
                        <span id="hero-cta-price">৳<?= $bnDigits(number_format($defaultPrice, 0)) ?></span>
                        <span>↓</span>
                    </a>
                </div>

                <div class="flex items-center justify-center gap-3 sm:gap-5 pt-1 text-[11px] sm:text-xs font-bold text-emerald-800 flex-wrap">
                    <span>✓ অগ্রিম ছাড়াই</span>
                    <span>✓ হাতে পেয়ে টাকা</span>
                    <span>✓ লগইন ছাড়াই অর্ডার</span>
                </div>
            </div>
        </section>

        <!-- 4. Compact Benefits Grid (2x2 on mobile, 4-col on desktop) -->
        <?php if (!empty($benefits)): ?>
        <section class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            <?php foreach ($benefits as $ben): ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-3 flex items-center gap-2.5 shadow-xs">
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-lg flex items-center justify-center shrink-0">
                    <?= htmlspecialchars($ben['icon'] ?: '✅') ?>
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-extrabold text-slate-900 leading-snug"><?= htmlspecialchars($ben['title']) ?></div>
                    <?php if (!empty($ben['desc'])): ?>
                        <div class="text-[11px] text-slate-500 leading-tight mt-0.5"><?= htmlspecialchars($ben['desc']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <!-- 5. Swipeable Customer Photo & Video Reviews -->
        <?php if (!empty($reviews)): ?>
        <section class="space-y-3">
            <div class="flex items-center justify-between px-1">
                <div class="flex items-center gap-2">
                    <span class="text-lg">⭐</span>
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900">কাস্টমার রিভিউ ও ভিডিও</h2>
                </div>
                <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">সোয়াইপ করুন →</span>
            </div>

            <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory pb-2 no-scrollbar">
                <?php foreach ($reviews as $rIdx => $rev):
                    $rPhoto = !empty($rev['image']) ? $imgUrl($rev['image']) : '';
                    $rVideo = trim((string)($rev['video_url'] ?? ''));
                    $rYtId  = \Models\LandingPage::extractYoutubeId($rVideo);
                    $rVThumb = !empty($rev['video_thumbnail'])
                        ? $imgUrl($rev['video_thumbnail'])
                        : ($rYtId ? "https://img.youtube.com/vi/{$rYtId}/hqdefault.jpg" : $rPhoto);
                    $hasBoth = ($rPhoto !== '' && $rVideo !== '');
                ?>
                <article class="snap-start shrink-0 w-[275px] sm:w-[300px] bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden flex flex-col">
                    <?php if ($rVideo !== ''): ?>
                        <!-- Review Video Card (with Custom Thumbnail or YouTube Thumbnail) -->
                        <div class="relative h-44 bg-slate-900 cursor-pointer group overflow-hidden" onclick="openVideoModal(<?= htmlspecialchars(json_encode($rVideo), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($rYtId), ENT_QUOTES) ?>)">
                            <?php if ($rVThumb): ?>
                                <img src="<?= htmlspecialchars($rVThumb) ?>" class="w-full h-full object-cover opacity-90 group-hover:scale-105 transition duration-300" alt="Video Review">
                            <?php endif; ?>
                            <span class="absolute top-2.5 left-2.5 px-2.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-extrabold shadow">▶ ভিডিও রিভিউ</span>
                            <div class="absolute inset-0 bg-black/25 flex items-center justify-center">
                                <div class="w-12 h-12 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-xl ring-4 ring-white/30 group-hover:scale-110 transition">
                                    <svg class="w-5 h-5 ml-0.5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </div>
                            </div>
                        </div>
                        <?php if ($hasBoth): ?>
                            <!-- If review ALSO has a photo, show clickable photo strip right below video! -->
                            <div class="px-3.5 pt-2.5 flex items-center gap-2">
                                <img src="<?= htmlspecialchars($rPhoto) ?>" onclick="openLightbox(this.src)" class="w-12 h-12 rounded-xl object-cover border border-slate-200 cursor-zoom-in shrink-0" alt="Customer Photo">
                                <button type="button" onclick="openLightbox(<?= htmlspecialchars(json_encode($rPhoto), ENT_QUOTES) ?>)" class="text-[11px] font-bold text-emerald-700 hover:underline cursor-pointer">📸 কাস্টমারের ছবি বড় করে দেখুন</button>
                            </div>
                        <?php endif; ?>
                    <?php elseif ($rPhoto !== ''): ?>
                        <!-- Review Photo Card -->
                        <div class="relative h-44 bg-slate-100 cursor-zoom-in overflow-hidden" onclick="openLightbox(<?= htmlspecialchars(json_encode($rPhoto), ENT_QUOTES) ?>)">
                            <img src="<?= htmlspecialchars($rPhoto) ?>" class="w-full h-full object-cover hover:scale-105 transition duration-300" alt="Customer Review Photo">
                            <span class="absolute top-2.5 left-2.5 px-2.5 py-0.5 rounded-full bg-slate-900/75 text-white text-[10px] font-bold">📸 ছবি রিভিউ</span>
                        </div>
                    <?php endif; ?>

                    <div class="p-3.5 flex-1 flex flex-col justify-between gap-2.5">
                        <div>
                            <div class="text-amber-400 text-xs tracking-wider mb-1"><?= str_repeat('★', max(1, min(5, (int)($rev['rating'] ?? 5)))) ?></div>
                            <?php if (!empty($rev['text'])): ?>
                                <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">"<?= htmlspecialchars($rev['text']) ?>"</p>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                            <span class="font-extrabold text-slate-900"><?= htmlspecialchars($rev['name']) ?></span>
                            <?php if (!empty($rev['location'])): ?>
                                <span class="text-[11px] font-bold text-emerald-700"><?= htmlspecialchars($rev['location']) ?> ✓</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- 6. Embedded One-Page Guest Checkout Section (#order-section — triggers InitiateCheckout when visible!) -->
        <section id="order-section" class="bg-white rounded-3xl border-2 border-emerald-600/25 shadow-lg overflow-hidden scroll-mt-16">
            <!-- Form Banner -->
            <div class="bg-gradient-to-r from-emerald-800 to-emerald-700 text-white px-4 sm:px-6 py-4 flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold">অর্ডার ফর্ম (৩০ সেকেন্ডে অর্ডার করুন)</h2>
                    <p class="text-xs text-emerald-100 mt-0.5">কোনো লগইন বা অগ্রিম টাকা লাগবে না — পণ্য হাতে পেয়ে টাকা দিন</p>
                </div>
                <span class="px-2.5 py-1 rounded-xl bg-amber-400 text-slate-950 text-xs font-black shrink-0">💵 COD</span>
            </div>

            <?php if ($lpError): ?>
                <div class="mx-4 sm:mx-6 mt-4 p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs sm:text-sm font-bold">
                    ⚠️ <?= htmlspecialchars($lpError) ?>
                </div>
            <?php endif; ?>

            <?php if ($dupBlock || $lpCallbackSuccess || $lpCallbackError): ?>
                <!-- 24h/48h Duplicate Order Guard + Re-Order / Callback Request Form -->
                <div id="duplicate-callback-box" class="m-4 sm:m-6 p-4 sm:p-6 rounded-2xl bg-gradient-to-br from-amber-50 via-white to-emerald-50 border-2 border-amber-400 shadow-md space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center text-2xl shrink-0">✅</div>
                        <div class="space-y-1">
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-extrabold">
                                <span>আপনার অর্ডারটি অলরেডি গ্রহণ করা হয়েছে</span>
                                <?php if (!empty($dupBlock['order_id'])): ?>
                                    <span>(#<?= $bnDigits((int)$dupBlock['order_id']) ?>)</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 leading-snug">
                                একই পণ্য <?= $bnDigits((int)($dupBlock['hours'] ?? ($page['duplicate_block_hours'] ?? 48))) ?> ঘণ্টার মধ্যে দ্বিতীয়বার সরাসরি অর্ডার করা যাবে না
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                                ডুপ্লিকেট অর্ডার এড়াতে একই পণ্যের জন্য একবারই অর্ডার নেওয়া হয় (অন্য যেকোনো পণ্য স্বাভাবিকভাবেই অর্ডার করতে পারবেন)। আপনি যদি <strong>রি-অর্ডার করতে চান</strong> বা অর্ডারে কোনো পরিবর্তন/প্রশ্ন থাকে, নিচে আপনার <strong>নাম, মোবাইল নম্বর ও ঠিকানা</strong> লিখে পাঠান — আমাদের টিম দ্রুত আপনাকে কল করবে।
                            </p>
                        </div>
                    </div>

                    <?php if ($lpCallbackSuccess): ?>
                        <div class="p-3.5 rounded-xl bg-emerald-100 border border-emerald-300 text-emerald-900 text-xs sm:text-sm font-extrabold">
                            ✅ <?= htmlspecialchars($lpCallbackSuccess) ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($lpCallbackError): ?>
                        <div class="p-3.5 rounded-xl bg-rose-100 border border-rose-300 text-rose-800 text-xs sm:text-sm font-bold">
                            ⚠️ <?= htmlspecialchars($lpCallbackError) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Direct Call & WhatsApp Buttons -->
                    <?php if ($supportPhoneRaw !== ''): ?>
                    <div class="p-3.5 rounded-2xl bg-white border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="text-[11px] font-bold text-slate-500">সরাসরি কথা বলতে কল বা হোয়াটসঅ্যাপ করুন</div>
                            <div class="text-base font-black text-slate-900 font-mono mt-0.5"><?= htmlspecialchars($supportPhoneRaw) ?></div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="<?= htmlspecialchars($telHref) ?>" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs transition">
                                <span>📞</span>
                                <span>সরাসরি কল করুন</span>
                            </a>
                            <?php if ($waHref !== ''): ?>
                            <a href="<?= htmlspecialchars($waHref) ?>" target="_blank" rel="noopener" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#25D366] hover:bg-[#1ebe5d] text-white text-xs font-extrabold shadow-xs transition">
                                <span>💬</span>
                                <span>হোয়াটসঅ্যাপ</span>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Callback / Re-Order Request Form -->
                    <?php if (!$lpCallbackSuccess): ?>
                    <form method="POST" action="<?= $base ?>/lp/callback-request" class="bg-white rounded-2xl border border-amber-200 p-4 space-y-3">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                        <input type="hidden" name="landing_page_id" value="<?= (int)$page['id'] ?>">
                        <input type="hidden" name="slug" value="<?= htmlspecialchars($page['slug']) ?>">
                        <input type="hidden" name="existing_order_id" value="<?= (int)($dupBlock['order_id'] ?? 0) ?>">

                        <div class="text-xs font-extrabold text-amber-900">📝 রি-অর্ডার বা কলব্যাকের জন্য আপনার তথ্য দিন:</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">আপনার নাম *</label>
                                <input type="text" name="customer_name" required value="<?= htmlspecialchars($dupBlock['customer_name'] ?? '') ?>" placeholder="আপনার পূর্ণ নাম লিখুন" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm focus:ring-2 focus:ring-emerald-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">মোবাইল নম্বর *</label>
                                <input type="tel" name="customer_phone" required inputmode="numeric" value="<?= htmlspecialchars($dupBlock['customer_phone'] ?? '') ?>" placeholder="01XXXXXXXXX" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm font-mono focus:ring-2 focus:ring-emerald-500 outline-none">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">আপনার ঠিকানা</label>
                            <input type="text" name="customer_address" value="<?= htmlspecialchars($dupBlock['customer_address'] ?? '') ?>" placeholder="বাসা/গ্রাম, থানা, জেলা..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm focus:ring-2 focus:ring-emerald-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">আপনার প্রশ্ন বা রি-অর্ডার বিবরণ (অপশনাল)</label>
                            <textarea name="query_note" rows="2" placeholder="যেমন: আমি আরও ৫ লিটার রি-অর্ডার করতে চাই / ঠিকানা পরিবর্তন করতে চাই..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm focus:ring-2 focus:ring-emerald-500 outline-none"></textarea>
                        </div>
                        <button type="submit" class="w-full py-3 px-4 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-sm font-extrabold shadow-sm transition cursor-pointer">
                            📞 কলব্যাক রিকোয়েস্ট পাঠান (টিম আপনাকে কল করবে)
                        </button>
                    </form>
                    <?php endif; ?>

                    <?php if (!empty($dupBlock['from_cookie'])): ?>
                        <div class="text-center">
                            <button type="button" onclick="document.getElementById('lp-checkout-form').classList.remove('hidden'); this.remove();" class="text-[11px] font-bold text-slate-500 hover:text-emerald-700 underline cursor-pointer">
                                অন্য মোবাইল নম্বর দিয়ে নতুন কারো জন্য অর্ডার করতে এখানে ক্লিক করুন
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form id="lp-checkout-form" method="POST" action="<?= $base ?>/lp/place-order" class="p-4 sm:p-6 space-y-6 <?= $dupBlock ? 'hidden' : '' ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                <input type="hidden" name="landing_page_id" value="<?= (int)$page['id'] ?>">

                <!-- STEP 1: Package / Variant Selection -->
                <?php if (!empty($variants)): ?>
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-emerald-700 text-white text-xs font-black flex items-center justify-center">১</span>
                            <h3 class="text-sm sm:text-base font-extrabold text-slate-900">প্যাকেজ সিলেক্ট করুন</h3>
                        </div>
                        <span class="text-[11px] font-bold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-full">
                            <?= $selectionMode === 'multi' ? 'একাধিক প্যাক বাছাই করা যাবে' : 'যেকোনো ১টি বাছাই করুন' ?>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <?php foreach ($variants as $vIdx => $v):
                            $isDef = ($vIdx === $defaultVariantIdx);
                            $price = (float)($v['price'] ?? 0);
                            $regPrice = (float)($v['regular_price'] ?? 0);
                            $savings = ($regPrice > $price) ? round($regPrice - $price) : 0;
                            $inFee = (float)($v['inside_fee'] ?? $page['zone1_default_fee'] ?? 0);
                            $outFee = (float)($v['outside_fee'] ?? $page['zone2_default_fee'] ?? 0);
                        ?>
                        <div class="variant-card relative rounded-2xl border-2 p-3.5 transition cursor-pointer select-none <?= $isDef ? 'variant-card-active' : 'border-slate-200 bg-white hover:border-emerald-300' ?>"
                             data-vidx="<?= $vIdx ?>"
                             onclick="toggleVariantCard(<?= $vIdx ?>, event)">

                            <?php if (!empty($v['badge'])): ?>
                                <span class="absolute -top-2.5 right-3 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold shadow-xs <?= $isDef ? 'bg-amber-400 text-slate-950' : 'bg-slate-900 text-white' ?>">
                                    <?= htmlspecialchars($v['badge']) ?>
                                </span>
                            <?php endif; ?>

                            <div class="flex items-start justify-between gap-2.5">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <input type="<?= $selectionMode === 'multi' ? 'checkbox' : 'radio' ?>"
                                           name="selected_variants[]"
                                           value="<?= $vIdx ?>"
                                           id="v_input_<?= $vIdx ?>"
                                           <?= $isDef ? 'checked' : '' ?>
                                           onchange="onVariantInputChange(<?= $vIdx ?>)"
                                           onclick="event.stopPropagation()"
                                           class="mt-1 w-4 h-4 accent-emerald-600 shrink-0 cursor-pointer">
                                    <div class="min-w-0">
                                        <div class="text-sm font-extrabold text-slate-900 leading-snug"><?= htmlspecialchars($v['label']) ?></div>
                                        <?php if (!empty($v['subtitle'])): ?>
                                            <div class="text-[11px] text-slate-500 mt-0.5"><?= htmlspecialchars($v['subtitle']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-base font-black text-emerald-700">৳<?= $bnDigits(number_format($price, 0)) ?></div>
                                    <?php if ($regPrice > $price): ?>
                                        <div class="text-[11px] text-slate-400 line-through">৳<?= $bnDigits(number_format($regPrice, 0)) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <?php if ($savings > 0): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 text-[10px] font-extrabold">৳<?= $bnDigits($savings) ?> ছাড়</span>
                                    <?php endif; ?>
                                    <?php if ($inFee == 0 && $outFee == 0): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">🚚 ফ্রি ডেলিভারি</span>
                                    <?php elseif ($inFee == 0): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">🚚 সদরে ফ্রি</span>
                                    <?php endif; ?>
                                </div>

                                <!-- Quantity Stepper -->
                                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white overflow-hidden" onclick="event.stopPropagation()">
                                    <button type="button" onclick="stepVariantQty(<?= $vIdx ?>, -1)" class="w-7 h-7 flex items-center justify-center text-slate-700 hover:bg-slate-100 font-black cursor-pointer">−</button>
                                    <input type="number" id="v_qty_<?= $vIdx ?>" name="variant_qty[<?= $vIdx ?>]" value="1" min="1" max="50" readonly class="w-8 h-7 text-center text-xs font-extrabold text-slate-900 bg-white focus:outline-none">
                                    <button type="button" onclick="stepVariantQty(<?= $vIdx ?>, 1)" class="w-7 h-7 flex items-center justify-center text-slate-700 hover:bg-slate-100 font-black cursor-pointer">+</button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Cross-Sell / Extra Add-on Products (with Product Thumbnail Photos) -->
                <?php if (!empty($crossSells)): ?>
                <div class="p-3.5 sm:p-4 rounded-2xl bg-amber-50/70 border border-amber-200 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-xs sm:text-sm font-extrabold text-amber-950 flex items-center gap-1.5">
                            <span>🎁</span>
                            <span>সাথে স্পেশাল অফারে যোগ করুন</span>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-white border border-amber-200 text-[10px] font-bold text-amber-800">আলাদা চার্জ নেই</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <?php foreach ($crossSells as $cIdx => $cs):
                            $csPrice = (float)($cs['price'] ?? 0);
                            $csReg   = (float)($cs['regular_price'] ?? 0);
                            $discPct = ($csReg > $csPrice && $csReg > 0) ? round((($csReg - $csPrice) / $csReg) * 100) : 0;
                            $csImg   = !empty($cs['image']) ? $imgUrl($cs['image']) : '';
                        ?>
                        <div class="addon-card bg-white rounded-2xl border-2 border-amber-200/80 p-2.5 flex items-center gap-3 transition cursor-pointer" data-aidx="<?= $cIdx ?>" onclick="toggleAddon(<?= $cIdx ?>)">
                            <input type="checkbox" name="selected_addons[]" value="<?= $cIdx ?>" id="addon_input_<?= $cIdx ?>" class="hidden">
                            <div class="relative w-16 h-16 rounded-xl overflow-hidden bg-amber-50 border border-amber-100 shrink-0 flex items-center justify-center">
                                <?php if ($csImg): ?>
                                    <img src="<?= htmlspecialchars($csImg) ?>" class="w-full h-full object-cover" alt="<?= htmlspecialchars($cs['name']) ?>">
                                <?php else: ?>
                                    <span class="text-2xl">🍯</span>
                                <?php endif; ?>
                                <?php if ($discPct > 0): ?>
                                    <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-black">-<?= $bnDigits($discPct) ?>%</span>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-extrabold text-slate-900 leading-snug line-clamp-2"><?= htmlspecialchars($cs['name']) ?></div>
                                <div class="flex items-baseline gap-1.5 mt-1">
                                    <span class="text-sm font-black text-emerald-700">৳<?= $bnDigits(number_format($csPrice, 0)) ?></span>
                                    <?php if ($csReg > $csPrice): ?>
                                        <span class="text-[11px] text-slate-400 line-through">৳<?= $bnDigits(number_format($csReg, 0)) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <button type="button" id="addon_btn_<?= $cIdx ?>" class="shrink-0 px-3 py-1.5 rounded-xl bg-amber-100 text-amber-900 text-xs font-extrabold transition cursor-pointer">
                                + যোগ
                            </button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- STEP 2: Dynamic Delivery Zone Selection -->
                <div class="space-y-3">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full bg-emerald-700 text-white text-xs font-black flex items-center justify-center">২</span>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900">ডেলিভারি এলাকা সিলেক্ট করুন</h3>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 sm:gap-3">
                        <label id="zone1-card" class="zone-card-active rounded-2xl border-2 p-3 sm:p-3.5 cursor-pointer transition block">
                            <div class="flex items-center justify-between gap-1">
                                <input type="radio" name="delivery_zone" value="zone1" checked onchange="onZoneChange()" class="w-4 h-4 accent-emerald-600">
                                <span id="zone1-fee-badge" class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[11px] font-extrabold">ফ্রি 🎉</span>
                            </div>
                            <div class="text-xs sm:text-sm font-extrabold text-slate-900 mt-2 leading-snug"><?= htmlspecialchars($page['zone1_name'] ?: 'চাঁদপুর সদরের মধ্যে') ?></div>
                            <?php if (!empty($page['zone1_subtitle'])): ?>
                                <div class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5"><?= htmlspecialchars($page['zone1_subtitle']) ?></div>
                            <?php endif; ?>
                        </label>

                        <label id="zone2-card" class="rounded-2xl border-2 border-slate-200 bg-white p-3 sm:p-3.5 cursor-pointer transition block">
                            <div class="flex items-center justify-between gap-1">
                                <input type="radio" name="delivery_zone" value="zone2" onchange="onZoneChange()" class="w-4 h-4 accent-emerald-600">
                                <span id="zone2-fee-badge" class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-extrabold">৳৮০</span>
                            </div>
                            <div class="text-xs sm:text-sm font-extrabold text-slate-900 mt-2 leading-snug"><?= htmlspecialchars($page['zone2_name'] ?: 'চাঁদপুর সদরের বাহিরে') ?></div>
                            <?php if (!empty($page['zone2_subtitle'])): ?>
                                <div class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5"><?= htmlspecialchars($page['zone2_subtitle']) ?></div>
                            <?php endif; ?>
                        </label>
                    </div>
                </div>

                <!-- STEP 3: Guest Name, Mobile, Address + Live Summary (Stacked on Mobile, 2-col on Desktop) -->
                <div class="space-y-3">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full bg-emerald-700 text-white text-xs font-black flex items-center justify-center">৩</span>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900">আপনার নাম ও ডেলিভারি ঠিকানা</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <!-- Guest Inputs -->
                        <div class="md:col-span-7 space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">আপনার নাম <span class="text-rose-600">*</span></label>
                                <input type="text" name="customer_name" required autocomplete="name" placeholder="যেমন: মোঃ রাশেদুল ইসলাম" class="w-full px-3.5 py-3 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">মোবাইল নম্বর (১১ ডিজিট) <span class="text-rose-600">*</span></label>
                                <input type="tel" name="customer_phone" required autocomplete="tel" inputmode="numeric" placeholder="01XXXXXXXXX" class="w-full px-3.5 py-3 rounded-xl border border-slate-300 text-sm font-mono focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">সম্পূর্ণ ঠিকানা <span class="text-rose-600">*</span></label>
                                <textarea name="customer_address" required rows="2" placeholder="বাসা নং, রোড/গ্রাম, বাজার/থানা, জেলা লিখুন..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">অতিরিক্ত কোনো নোট (অপশনাল)</label>
                                <input type="text" name="order_note" placeholder="যেমন: সকাল ১০টার আগে কল করবেন" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none">
                            </div>
                        </div>

                        <!-- Live Order Summary -->
                        <div class="md:col-span-5">
                            <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 space-y-3">
                                <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
                                    <span class="text-xs font-extrabold text-slate-900">🧾 অর্ডার সামারি</span>
                                    <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">ক্যাশ অন ডেলিভারি</span>
                                </div>
                                <div id="summary-lines" class="space-y-2 text-xs text-slate-700"></div>
                                <div class="border-t border-slate-200 pt-2.5 space-y-1.5 text-xs">
                                    <div class="flex justify-between">
                                        <span class="text-slate-600">সাবটোটাল</span>
                                        <span id="summary-subtotal" class="font-bold text-slate-900">৳০</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-600">ডেলিভারি চার্জ</span>
                                        <span id="summary-delivery" class="font-bold text-emerald-700">ফ্রি 🎉</span>
                                    </div>
                                    <div class="flex justify-between items-center pt-2 border-t border-slate-200 text-base font-black text-slate-900">
                                        <span>সর্বমোট বিল</span>
                                        <span id="summary-total" class="text-emerald-700">৳০</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" id="lp-submit-btn" class="w-full py-4 px-6 rounded-2xl bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white text-base sm:text-lg font-extrabold shadow-xl shadow-emerald-600/30 transition flex items-center justify-center gap-2 cursor-pointer">
                    <span>✅ অর্ডার কনফার্ম করুন</span>
                    <span>—</span>
                    <span id="submit-btn-total">৳<?= $bnDigits(number_format($defaultPrice, 0)) ?></span>
                </button>
                <p class="text-center text-[11px] text-slate-500">🔒 কোনো অ্যাকাউন্ট তৈরি করতে হবে না • অর্ডার করার পর আমাদের প্রতিনিধি কল করে কনফার্ম করবেন</p>
            </form>
        </section>
    </main>

    <!-- Sticky Mobile Bottom Order Bar -->
    <div id="mobile-sticky-bar" class="fixed bottom-0 inset-x-0 z-30 sm:hidden bg-white/95 backdrop-blur border-t border-slate-200 px-3.5 py-2.5 shadow-[0_-6px_20px_rgba(0,0,0,0.08)] flex items-center justify-between gap-3 transition-transform duration-300">
        <div>
            <div class="text-[10px] font-bold text-slate-500">সর্বমোট মূল্য</div>
            <div id="sticky-bar-total" class="text-lg font-black text-emerald-700 leading-none">৳<?= $bnDigits(number_format($defaultPrice, 0)) ?></div>
        </div>
        <a href="#order-section" class="flex-1 py-2.5 px-4 rounded-xl bg-emerald-600 text-white text-sm font-extrabold text-center shadow-md">
            এখনই অর্ডার করুন ↓
        </a>
    </div>

    <!-- Photo Lightbox Modal -->
    <div id="lp-lightbox" onclick="closeLightbox()" class="fixed inset-0 z-50 hidden bg-black/90 backdrop-blur-xs items-center justify-center p-4">
        <button type="button" onclick="closeLightbox()" class="absolute top-4 right-4 w-10 h-10 rounded-full bg-white/20 text-white text-xl font-bold flex items-center justify-center cursor-pointer">✕</button>
        <img id="lp-lightbox-img" src="" class="max-w-full max-h-[88vh] rounded-2xl shadow-2xl object-contain" alt="" onclick="event.stopPropagation()">
    </div>

    <!-- Video Player Modal (YouTube Embed & MP4) -->
    <div id="lp-video-modal" onclick="closeVideoModal()" class="fixed inset-0 z-50 hidden bg-black/90 backdrop-blur-xs items-center justify-center p-3 sm:p-6">
        <div class="relative w-full max-w-2xl bg-black rounded-2xl overflow-hidden shadow-2xl" onclick="event.stopPropagation()">
            <button type="button" onclick="closeVideoModal()" class="absolute top-2.5 right-2.5 z-20 w-9 h-9 rounded-full bg-black/70 text-white text-base font-bold flex items-center justify-center cursor-pointer">✕</button>
            <div id="lp-video-container" class="w-full aspect-video bg-black"></div>
        </div>
    </div>

<script>
// ═══════════════════════════════════════════════════════════════════════
// LANDING PAGE DATA & STATE
// ═══════════════════════════════════════════════════════════════════════
const LP_CONFIG = {
    id: <?= (int)$page['id'] ?>,
    slug: <?= json_encode($page['slug'], JSON_UNESCAPED_UNICODE) ?>,
    title: <?= json_encode($page['title'], JSON_UNESCAPED_UNICODE) ?>,
    productId: <?= json_encode((string)($page['product_id'] ?: $page['id'])) ?>,
    base: <?= json_encode($base) ?>,
    selectionMode: <?= json_encode($selectionMode) ?>,
    zone1DefaultFee: <?= (float)($page['zone1_default_fee'] ?? 40) ?>,
    zone2DefaultFee: <?= (float)($page['zone2_default_fee'] ?? 80) ?>,
    countdownHours: <?= (int)($page['countdown_hours'] ?? 4) ?>,
    activePixelId: <?= json_encode($activePixelId ?: '') ?>,
    variants: <?= json_encode(array_values($variants), JSON_UNESCAPED_UNICODE) ?>,
    crossSells: <?= json_encode(array_values($crossSells), JSON_UNESCAPED_UNICODE) ?>,
    mediaSlides: <?= json_encode($mediaSlides, JSON_UNESCAPED_UNICODE) ?>,
};

function toBn(num) {
    return String(num).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]);
}
function fmtTk(amount) {
    return '৳' + toBn(Math.round(amount).toLocaleString('en-US'));
}

// ═══════════════════════════════════════════════════════════════════════
// HERO MULTI-IMAGE & VIDEO GALLERY + AUTO 3s SLIDESHOW + MODALS
// ═══════════════════════════════════════════════════════════════════════
let currentHeroSlideIdx = 0;
let heroAutoTimer = null;
let heroVideoPlaying = false;
let heroHoverPaused = false;

function startHeroAutoSlide() {
    stopHeroAutoSlide();
    if (!LP_CONFIG.mediaSlides || LP_CONFIG.mediaSlides.length <= 1) return;
    heroAutoTimer = setInterval(() => {
        if (heroVideoPlaying || heroHoverPaused || document.hidden) return;
        const lbOpen = !document.getElementById('lp-lightbox').classList.contains('hidden');
        const vmOpen = !document.getElementById('lp-video-modal').classList.contains('hidden');
        if (lbOpen || vmOpen) return;
        nextHeroSlide(false);
    }, 3000);
}

function stopHeroAutoSlide() {
    if (heroAutoTimer) {
        clearInterval(heroAutoTimer);
        heroAutoTimer = null;
    }
}

function nextHeroSlide(manual) {
    if (!LP_CONFIG.mediaSlides || LP_CONFIG.mediaSlides.length <= 1) return;
    const nextIdx = (currentHeroSlideIdx + 1) % LP_CONFIG.mediaSlides.length;
    selectHeroSlide(nextIdx, !!manual);
}

function prevHeroSlide() {
    if (!LP_CONFIG.mediaSlides || LP_CONFIG.mediaSlides.length <= 1) return;
    const prevIdx = (currentHeroSlideIdx - 1 + LP_CONFIG.mediaSlides.length) % LP_CONFIG.mediaSlides.length;
    selectHeroSlide(prevIdx, true);
}

function selectHeroSlide(idx, resetTimer) {
    const sl = LP_CONFIG.mediaSlides[idx];
    if (!sl) return;
    currentHeroSlideIdx = idx;
    heroVideoPlaying = false;

    const stage = document.getElementById('hero-media-stage');
    stage.style.opacity = '0.35';
    setTimeout(() => {
        if (sl.type === 'image') {
            stage.innerHTML = `<img src="${escapeHtml(sl.src)}" onclick="openLightbox(this.src)" class="w-full h-full object-contain bg-white cursor-zoom-in" alt="">`;
        } else {
            const thumbImg = sl.thumb
                ? `<img src="${escapeHtml(sl.thumb)}" class="w-full h-full object-cover opacity-95 group-hover:scale-105 transition duration-300" alt="">`
                : `<div class="w-full h-full bg-gradient-to-br from-emerald-900 to-slate-900"></div>`;
            stage.innerHTML = `
                <div class="w-full h-full relative cursor-pointer group" onclick="playHeroVideo(${idx})">
                    ${thumbImg}
                    <div class="absolute inset-0 bg-black/30 flex flex-col items-center justify-center gap-2">
                        <div class="w-16 h-16 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-2xl ring-4 ring-white/30 group-hover:scale-110 transition">
                            <svg class="w-7 h-7 ml-1" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-black/70 text-white text-xs font-bold">ভিডিও দেখতে ক্লিক করুন</span>
                    </div>
                </div>`;
        }
        stage.style.opacity = '1';
    }, 90);

    const counterEl = document.getElementById('hero-slide-counter');
    if (counterEl) {
        counterEl.textContent = `${toBn(idx + 1)} / ${toBn(LP_CONFIG.mediaSlides.length)}`;
    }

    document.querySelectorAll('.hero-thumb-btn').forEach(btn => {
        const bIdx = parseInt(btn.getAttribute('data-slide-btn'), 10);
        if (bIdx === idx) {
            btn.classList.add('border-emerald-600', 'ring-2', 'ring-emerald-200');
            btn.classList.remove('border-slate-200', 'opacity-80');
        } else {
            btn.classList.remove('border-emerald-600', 'ring-2', 'ring-emerald-200');
            btn.classList.add('border-slate-200', 'opacity-80');
        }
    });

    if (resetTimer) {
        startHeroAutoSlide();
    }
}

function playHeroVideo(idx) {
    const sl = LP_CONFIG.mediaSlides[idx];
    if (!sl) return;
    heroVideoPlaying = true;
    stopHeroAutoSlide();
    const stage = document.getElementById('hero-media-stage');
    if (sl.youtube_id) {
        stage.innerHTML = `<iframe class="w-full h-full" src="https://www.youtube.com/embed/${encodeURIComponent(sl.youtube_id)}?autoplay=1&rel=0" frameborder="0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>`;
    } else {
        stage.innerHTML = `<video class="w-full h-full bg-black" controls autoplay playsinline><source src="${escapeHtml(sl.src)}"></video>`;
    }
}

function openLightbox(src) {
    const lb = document.getElementById('lp-lightbox');
    document.getElementById('lp-lightbox-img').src = src;
    lb.classList.remove('hidden');
    lb.classList.add('flex');
}
function closeLightbox() {
    const lb = document.getElementById('lp-lightbox');
    lb.classList.add('hidden');
    lb.classList.remove('flex');
}

function openVideoModal(url, youtubeId) {
    const modal = document.getElementById('lp-video-modal');
    const container = document.getElementById('lp-video-container');
    if (youtubeId) {
        container.innerHTML = `<iframe class="w-full h-full" src="https://www.youtube.com/embed/${encodeURIComponent(youtubeId)}?autoplay=1&rel=0" frameborder="0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>`;
    } else {
        container.innerHTML = `<video class="w-full h-full" controls autoplay playsinline><source src="${escapeHtml(url)}"></video>`;
    }
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}
function closeVideoModal() {
    const modal = document.getElementById('lp-video-modal');
    document.getElementById('lp-video-container').innerHTML = '';
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function escapeHtml(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

// ═══════════════════════════════════════════════════════════════════════
// LIVE CART, VARIANTS, CROSS-SELLS & DYNAMIC DELIVERY PRICING
// ═══════════════════════════════════════════════════════════════════════
function getCurrentCartSnapshot() {
    const items = [];
    const contents = [];
    const contentIds = [];
    let subtotal = 0;
    let numItems = 0;
    let zone1Fees = [];
    let zone2Fees = [];

    LP_CONFIG.variants.forEach((v, idx) => {
        const input = document.getElementById('v_input_' + idx);
        if (input && input.checked) {
            const qtyEl = document.getElementById('v_qty_' + idx);
            const qty = Math.max(1, parseInt(qtyEl ? qtyEl.value : '1', 10) || 1);
            const price = parseFloat(v.price || 0);
            subtotal += price * qty;
            numItems += qty;
            zone1Fees.push(parseFloat(v.inside_fee ?? LP_CONFIG.zone1DefaultFee));
            zone2Fees.push(parseFloat(v.outside_fee ?? LP_CONFIG.zone2DefaultFee));
            items.push({ label: v.label, qty, total: price * qty });
            contentIds.push(LP_CONFIG.productId);
            contents.push({ id: LP_CONFIG.productId, quantity: qty, item_price: price });
        }
    });

    LP_CONFIG.crossSells.forEach((cs, idx) => {
        const chk = document.getElementById('addon_input_' + idx);
        if (chk && chk.checked) {
            const price = parseFloat(cs.price || 0);
            subtotal += price;
            numItems += 1;
            const cid = String(cs.product_id || ('addon_' + idx));
            items.push({ label: '+ ' + cs.name, qty: 1, total: price });
            contentIds.push(cid);
            contents.push({ id: cid, quantity: 1, item_price: price });
        }
    });

    const z1Fee = zone1Fees.length ? Math.min(...zone1Fees) : LP_CONFIG.zone1DefaultFee;
    const z2Fee = zone2Fees.length ? Math.min(...zone2Fees) : LP_CONFIG.zone2DefaultFee;
    const selectedZone = (document.querySelector('input[name="delivery_zone"]:checked') || {}).value || 'zone1';
    const deliveryFee = selectedZone === 'zone2' ? z2Fee : z1Fee;
    const grandTotal = subtotal + deliveryFee;

    return {
        items,
        subtotal,
        z1Fee,
        z2Fee,
        selectedZone,
        deliveryFee,
        grandTotal,
        numItems,
        contentIds: [...new Set(contentIds.length ? contentIds : [LP_CONFIG.productId])],
        contents,
    };
}

function recalcSummary(trackCartAction) {
    const snap = getCurrentCartSnapshot();

    // Update variant card highlights
    LP_CONFIG.variants.forEach((_, idx) => {
        const input = document.getElementById('v_input_' + idx);
        const card = document.querySelector(`.variant-card[data-vidx="${idx}"]`);
        if (card && input) {
            card.classList.toggle('variant-card-active', input.checked);
        }
    });

    // Update zone fee badges & highlight
    const z1Badge = document.getElementById('zone1-fee-badge');
    const z2Badge = document.getElementById('zone2-fee-badge');
    if (z1Badge) {
        z1Badge.textContent = snap.z1Fee === 0 ? 'ফ্রি 🎉' : fmtTk(snap.z1Fee);
        z1Badge.className = snap.z1Fee === 0
            ? 'px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[11px] font-extrabold'
            : 'px-2 py-0.5 rounded-full bg-slate-100 text-slate-800 text-[11px] font-extrabold';
    }
    if (z2Badge) {
        z2Badge.textContent = snap.z2Fee === 0 ? 'ফ্রি 🎉' : fmtTk(snap.z2Fee);
        z2Badge.className = snap.z2Fee === 0
            ? 'px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[11px] font-extrabold'
            : 'px-2 py-0.5 rounded-full bg-slate-100 text-slate-800 text-[11px] font-extrabold';
    }
    document.getElementById('zone1-card').classList.toggle('zone-card-active', snap.selectedZone === 'zone1');
    document.getElementById('zone2-card').classList.toggle('zone-card-active', snap.selectedZone === 'zone2');

    // Render summary lines
    const linesEl = document.getElementById('summary-lines');
    linesEl.innerHTML = snap.items.map(it => `
        <div class="flex justify-between gap-2">
            <span class="text-slate-700">${escapeHtml(it.label)} × ${toBn(it.qty)}</span>
            <span class="font-bold text-slate-900 shrink-0">${fmtTk(it.total)}</span>
        </div>
    `).join('');

    document.getElementById('summary-subtotal').textContent = fmtTk(snap.subtotal);
    const delEl = document.getElementById('summary-delivery');
    delEl.textContent = snap.deliveryFee === 0 ? 'ফ্রি 🎉' : fmtTk(snap.deliveryFee);
    delEl.className = snap.deliveryFee === 0 ? 'font-extrabold text-emerald-700' : 'font-bold text-slate-900';

    const totalFormatted = fmtTk(snap.grandTotal);
    document.getElementById('summary-total').textContent = totalFormatted;
    document.getElementById('submit-btn-total').textContent = totalFormatted;
    const heroPrice = document.getElementById('hero-cta-price');
    if (heroPrice) heroPrice.textContent = fmtTk(snap.subtotal || snap.grandTotal);
    const stickyPrice = document.getElementById('sticky-bar-total');
    if (stickyPrice) stickyPrice.textContent = totalFormatted;

    if (trackCartAction) {
        lpTrackPixel('CartUpdated', {
            action: trackCartAction,
            currency: 'BDT',
            value: snap.grandTotal,
            subtotal: snap.subtotal,
            delivery_fee: snap.deliveryFee,
            delivery_zone: snap.selectedZone,
            content_name: LP_CONFIG.title,
            content_type: 'product',
            content_ids: snap.contentIds,
            contents: snap.contents,
            num_items: snap.numItems,
        }, true);
    }
}

function toggleVariantCard(idx, ev) {
    const input = document.getElementById('v_input_' + idx);
    if (!input) return;
    if (LP_CONFIG.selectionMode === 'multi') {
        // Prevent unchecking the very last remaining selected variant
        const checkedCount = document.querySelectorAll('input[name="selected_variants[]"]:checked').length;
        if (input.checked && checkedCount <= 1) return;
        input.checked = !input.checked;
    } else {
        input.checked = true;
    }
    recalcSummary('variant_changed');
}

function onVariantInputChange(idx) {
    if (LP_CONFIG.selectionMode === 'multi') {
        const checkedCount = document.querySelectorAll('input[name="selected_variants[]"]:checked').length;
        if (checkedCount === 0) {
            document.getElementById('v_input_' + idx).checked = true;
            return;
        }
    }
    recalcSummary('variant_changed');
}

function stepVariantQty(idx, delta) {
    const qtyEl = document.getElementById('v_qty_' + idx);
    const input = document.getElementById('v_input_' + idx);
    if (!qtyEl) return;
    let val = parseInt(qtyEl.value || '1', 10) + delta;
    val = Math.max(1, Math.min(50, val));
    qtyEl.value = val;
    if (input && !input.checked) {
        input.checked = true;
    }
    recalcSummary('quantity_changed');
}

function toggleAddon(idx) {
    const chk = document.getElementById('addon_input_' + idx);
    const card = document.querySelector(`.addon-card[data-aidx="${idx}"]`);
    const btn = document.getElementById('addon_btn_' + idx);
    if (!chk) return;
    chk.checked = !chk.checked;
    if (card) card.classList.toggle('addon-card-active', chk.checked);
    if (btn) {
        btn.textContent = chk.checked ? '✓ যুক্ত' : '+ যোগ';
        btn.className = chk.checked
            ? 'shrink-0 px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-extrabold transition cursor-pointer'
            : 'shrink-0 px-3 py-1.5 rounded-xl bg-amber-100 text-amber-900 text-xs font-extrabold transition cursor-pointer';
    }
    recalcSummary(chk.checked ? 'addon_added' : 'addon_removed');
}

function onZoneChange() {
    recalcSummary('delivery_zone_changed');
}

// ═══════════════════════════════════════════════════════════════════════
// COMPLETE META PIXEL + CAPI EVENT TRACKING ENGINE
// Events: PageView, ViewContent, AddToCart (on scroll start), ScrollDepth,
//         TimeOnPage (every 20s), CartUpdated, InitiateCheckout (checkout visible)
// ═══════════════════════════════════════════════════════════════════════
function generateEventId(eventName) {
    return 'lp_' + LP_CONFIG.id + '_' + eventName.toLowerCase() + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
}

function lpTrackPixel(eventName, customData, isCustomEvent) {
    customData = customData || {};
    const eventId = generateEventId(eventName);

    // 1. Fire Meta Browser Pixel (Standard vs Custom) with deduplication eventID
    if (typeof window.fbq === 'function' && LP_CONFIG.activePixelId) {
        try {
            if (isCustomEvent) {
                fbq('trackCustom', eventName, customData, { eventID: eventId });
            } else {
                fbq('track', eventName, customData, { eventID: eventId });
            }
        } catch (e) {}
    }

    // 2. Dispatch to Server CAPI + Admin Pixel Monitor Log with the EXACT SAME event_id
    try {
        const body = JSON.stringify({
            landing_page_id: LP_CONFIG.id,
            slug: LP_CONFIG.slug,
            event_name: eventName,
            event_id: eventId,
            custom_data: customData,
            source_url: window.location.href,
        });
        const endpoint = LP_CONFIG.base + '/api/lp/pixel-track';
        if (navigator.sendBeacon) {
            navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }));
        } else {
            fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, keepalive: true }).catch(() => {});
        }
    } catch (e) {}
}

// Initialize everything on DOM ready
document.addEventListener('DOMContentLoaded', () => {
    recalcSummary(null);

    // Start automatic 3-second Hero Slideshow (pause on hover / video play)
    const heroWrap = document.getElementById('hero-media-wrapper');
    if (heroWrap) {
        heroWrap.addEventListener('mouseenter', () => { heroHoverPaused = true; });
        heroWrap.addEventListener('mouseleave', () => { heroHoverPaused = false; });
    }
    startHeroAutoSlide();

    const initialSnap = getCurrentCartSnapshot();

    // 1. PageView (immediately on visit)
    lpTrackPixel('PageView', {
        content_name: LP_CONFIG.title,
        landing_page_slug: LP_CONFIG.slug,
    }, false);

    // 2. ViewContent (immediately on visit)
    lpTrackPixel('ViewContent', {
        currency: 'BDT',
        value: initialSnap.subtotal || initialSnap.grandTotal,
        content_name: LP_CONFIG.title,
        content_type: 'product',
        content_ids: initialSnap.contentIds,
        contents: initialSnap.contents,
    }, false);

    // 3. AddToCart (triggers ONCE as soon as visitor starts scrolling) + ScrollDepth (25/50/75/90%)
    let addToCartFired = false;
    const scrollMilestones = [25, 50, 75, 90];
    const firedScrolls = new Set();

    window.addEventListener('scroll', () => {
        const scrollTop = window.scrollY || document.documentElement.scrollTop || 0;

        // Trigger AddToCart automatically when user starts scrolling (> 40px)
        if (!addToCartFired && scrollTop > 40) {
            addToCartFired = true;
            const snap = getCurrentCartSnapshot();
            lpTrackPixel('AddToCart', {
                currency: 'BDT',
                value: snap.subtotal || snap.grandTotal,
                content_name: LP_CONFIG.title,
                content_type: 'product',
                content_ids: snap.contentIds,
                contents: snap.contents,
                num_items: snap.numItems,
                trigger: 'scroll_start',
            }, false);
        }

        // ScrollDepth percentage milestones
        const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
        const pct = Math.min(100, Math.round((scrollTop / docHeight) * 100));
        scrollMilestones.forEach(m => {
            if (pct >= m && !firedScrolls.has(m)) {
                firedScrolls.add(m);
                lpTrackPixel('ScrollDepth', {
                    scroll_percent: m,
                    content_name: LP_CONFIG.title,
                    landing_page_slug: LP_CONFIG.slug,
                }, true);
            }
        });
    }, { passive: true });

    // 4. TimeOnPage — fires EVERY 20 SECONDS while page tab is visible (up to 600s)
    let activeSeconds = 0;
    let timeInterval = setInterval(() => {
        if (document.hidden) return;
        activeSeconds += 20;
        lpTrackPixel('TimeOnPage', {
            seconds_on_page: activeSeconds,
            content_name: LP_CONFIG.title,
            landing_page_slug: LP_CONFIG.slug,
        }, true);
        if (activeSeconds >= 600) {
            clearInterval(timeInterval);
        }
    }, 20000);

    // 5. InitiateCheckout — triggers AUTOMATICALLY as soon as #order-section (checkout form) becomes visible
    let initiateCheckoutFired = false;
    const orderSection = document.getElementById('order-section');
    const stickyBar = document.getElementById('mobile-sticky-bar');
    if (orderSection && 'IntersectionObserver' in window) {
        const obs = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                // Hide sticky bottom bar when checkout form is on screen
                if (stickyBar) {
                    stickyBar.style.transform = entry.isIntersecting ? 'translateY(120%)' : 'translateY(0)';
                }
                if (entry.isIntersecting && !initiateCheckoutFired) {
                    initiateCheckoutFired = true;
                    const snap = getCurrentCartSnapshot();
                    lpTrackPixel('InitiateCheckout', {
                        currency: 'BDT',
                        value: snap.grandTotal,
                        content_name: LP_CONFIG.title,
                        content_type: 'product',
                        content_ids: snap.contentIds,
                        contents: snap.contents,
                        num_items: snap.numItems,
                        trigger: 'checkout_form_visible',
                    }, false);
                }
            });
        }, { threshold: 0.15 });
        obs.observe(orderSection);
    }

    // 6. Countdown Timer (persisted per session)
    const cdEl = document.getElementById('lp-countdown');
    if (cdEl && LP_CONFIG.countdownHours > 0) {
        const key = 'lp_cd_end_' + LP_CONFIG.id;
        let endTs = parseInt(sessionStorage.getItem(key) || '0', 10);
        if (!endTs || endTs < Date.now()) {
            endTs = Date.now() + LP_CONFIG.countdownHours * 3600 * 1000;
            sessionStorage.setItem(key, String(endTs));
        }
        const tick = () => {
            const rem = Math.max(0, Math.floor((endTs - Date.now()) / 1000));
            const h = String(Math.floor(rem / 3600)).padStart(2, '0');
            const m = String(Math.floor((rem % 3600) / 60)).padStart(2, '0');
            const s = String(rem % 60).padStart(2, '0');
            cdEl.textContent = `${h}:${m}:${s}`;
        };
        tick();
        setInterval(tick, 1000);
    }

    // Prevent double-click form submission
    const form = document.getElementById('lp-checkout-form');
    if (form) {
        form.addEventListener('submit', () => {
            const btn = document.getElementById('lp-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-75');
                btn.innerHTML = '<span>⏳ অর্ডার কনফার্ম হচ্ছে...</span>';
            }
        });
    }
});
</script>
</body>
</html>
