<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$isEdit = !empty($page);
$actionUrl = $isEdit ? ($base . '/admin/landing-pages/update') : ($base . '/admin/landing-pages/store');

$imgUrl = function ($path) use ($base) {
    if (empty($path)) return '';
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) return $path;
    $clean = preg_replace('#^/sodai-dorkar/public/#', '/', $path);
    return $base . '/' . ltrim($clean, '/');
};

$heroImages = $page['hero_images'] ?? [];
$variants   = $page['variants'] ?? [
    ['label' => '১ লিটার প্যাকেজ', 'subtitle' => 'ট্রায়াল প্যাক', 'base_qty' => 1, 'price' => 220, 'regular_price' => 250, 'badge' => '', 'is_default' => false, 'inside_fee' => 40, 'outside_fee' => 80],
    ['label' => '৫ লিটার প্যাকেজ', 'subtitle' => 'সবচেয়ে জনপ্রিয় প্যাক', 'base_qty' => 5, 'price' => 950, 'regular_price' => 1100, 'badge' => '⭐ সেরা অফার • সদরে ফ্রি', 'is_default' => true, 'inside_fee' => 0, 'outside_fee' => 50],
];
$crossSells = $page['cross_sells'] ?? [];
$benefits   = $page['benefits'] ?? [
    ['icon' => '🌴', 'title' => 'সরাসরি বাগান', 'desc' => 'ভোরের টাটকা পণ্য'],
    ['icon' => '🧪', 'title' => '১০০% খাঁটি', 'desc' => 'কেমিক্যালমুক্ত'],
    ['icon' => '❄️', 'title' => 'ফুড-গ্রেড প্যাক', 'desc' => 'নিরাপদ প্যাকেজিং'],
    ['icon' => '🚚', 'title' => 'দ্রুত ডেলিভারি', 'desc' => 'হোম ডেলিভারি'],
];
$reviews    = $page['reviews'] ?? [
    ['name' => 'তানভীর আহমেদ', 'location' => 'চাঁদপুর সদর', 'rating' => 5, 'text' => 'অসাধারণ কোয়ালিটি এবং দ্রুত ডেলিভারি পেয়েছি!', 'image' => '', 'video_url' => '', 'video_thumbnail' => ''],
];

$productsListJson = [];
foreach ($products as $pr) {
    $productsListJson[] = [
        'id'            => (int)$pr['id'],
        'name'          => $pr['name'],
        'sell_price'    => (float)($pr['sell_price'] ?? 0),
        'regular_price' => (float)($pr['regular_price'] ?? 0),
        'image_path'    => $pr['image_path'] ?? '',
    ];
}
ob_start();
?>

<form method="POST" action="<?= $actionUrl ?>" enctype="multipart/form-data" class="max-w-6xl mx-auto space-y-6 pb-20">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int)$page['id'] ?>">
    <?php endif; ?>

    <!-- Sticky Action Header -->
    <div class="sticky top-0 z-20 bg-white/95 backdrop-blur border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="<?= $base ?>/admin/landing-pages" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-600">←</a>
            <div>
                <h1 class="text-lg font-extrabold text-slate-900"><?= $isEdit ? 'ল্যান্ডিং পেজ এডিট করুন' : 'নতুন ল্যান্ডিং পেজ তৈরি করুন' ?></h1>
                <?php if ($isEdit): ?>
                    <p class="text-xs text-emerald-700 font-semibold">লাইভ লিংক: <a href="<?= $base ?>/lp/<?= rawurlencode($page['slug']) ?>" target="_blank" class="underline">/lp/<?= htmlspecialchars($page['slug']) ?> ↗</a></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="flex items-center gap-2.5">
            <?php if ($isEdit): ?>
                <a href="<?= $base ?>/lp/<?= rawurlencode($page['slug']) ?>" target="_blank" class="px-3.5 py-2 rounded-xl bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 text-xs font-bold">
                    👁️ লাইভ প্রিভিউ
                </a>
                <a href="<?= $base ?>/admin/landing-pages/pixel-logs?lp_id=<?= (int)$page['id'] ?>" class="px-3.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 text-xs font-bold">
                    📊 পিক্সেল লগ
                </a>
            <?php endif; ?>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-sm cursor-pointer">
                💾 সেভ ও পাবলিশ করুন
            </button>
        </div>
    </div>

    <!-- 1. Campaign Identity & Product Link -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
            <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">১</span>
            ক্যাম্পেইন তথ্য ও মূল প্রোডাক্ট সংযোগ
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">ক্যাম্পেইন নাম *</label>
                <input type="text" name="title" required value="<?= htmlspecialchars($page['title'] ?? '') ?>" placeholder="যেমন: রাজশাহীর খাঁটি খেজুরের রস" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">URL স্লাগ (ইংরেজিতে) *</label>
                <div class="flex items-center rounded-xl border border-slate-300 overflow-hidden bg-slate-50">
                    <span class="px-2.5 text-xs font-bold text-slate-500 select-none">/lp/</span>
                    <input type="text" name="slug" required value="<?= htmlspecialchars($page['slug'] ?? '') ?>" placeholder="khejur-ros" class="w-full px-2.5 py-2.5 bg-white text-sm font-mono focus:outline-none">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">মূল প্রোডাক্ট সিলেক্ট করুন (স্টক ও ভেরিয়েন্ট সিঙ্ক)</label>
                <div class="flex gap-2">
                    <select id="lp_product_id" name="product_id" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:ring-2 focus:ring-emerald-500 outline-none">
                        <option value="">-- প্রোডাক্ট বাছাই করুন --</option>
                        <?php foreach ($products as $prod): ?>
                            <option value="<?= (int)$prod['id'] ?>" <?= (int)($page['product_id'] ?? 0) === (int)$prod['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($prod['name']) ?> (৳<?= number_format((float)$prod['sell_price'], 0) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" onclick="syncProductVariants()" class="shrink-0 px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold cursor-pointer" title="প্রোডাক্টের ভেরিয়েন্ট অটো লোড করুন">
                        🔄 সিঙ্ক
                    </button>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 pt-1">
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-slate-700 mb-1">উপরের আর্জেন্সি স্ট্রিপ (খুব সংক্ষিপ্ত ১ লাইন)</label>
                <input type="text" name="urgency_text" value="<?= htmlspecialchars($page['urgency_text'] ?? '🔥 ৫ লিটারে চাঁদপুর সদরে ফ্রি ডেলিভারি!') ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">কাউন্টডাউন টাইমার (ঘণ্টা, 0=বন্ধ)</label>
                <input type="number" min="0" max="72" name="countdown_hours" value="<?= (int)($page['countdown_hours'] ?? 4) ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">হটলাইন / কল নম্বর</label>
                <input type="text" name="hotline_phone" value="<?= htmlspecialchars($page['hotline_phone'] ?? $defaultPhone) ?>" placeholder="01609-448066" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">💬 হোয়াটসঅ্যাপ নম্বর (খালি রাখলে হটলাইন নম্বর ব্যবহৃত হবে)</label>
                <input type="text" name="whatsapp_phone" value="<?= htmlspecialchars($page['whatsapp_phone'] ?? '') ?>" placeholder="01609-448066" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">🛡️ একই প্রোডাক্টে ডুপ্লিকেট অর্ডার ব্লক সময়</label>
                <select name="duplicate_block_hours" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm font-bold">
                    <?php $curBlock = isset($page['duplicate_block_hours']) ? (int)$page['duplicate_block_hours'] : 48; ?>
                    <option value="24" <?= $curBlock === 24 ? 'selected' : '' ?>>২৪ ঘণ্টা (১ দিনে একবার অর্ডার)</option>
                    <option value="48" <?= $curBlock === 48 ? 'selected' : '' ?>>৪৮ ঘণ্টা (২ দিনে একবার অর্ডার — রেকমেন্ডেড)</option>
                    <option value="72" <?= $curBlock === 72 ? 'selected' : '' ?>>৭২ ঘণ্টা (৩ দিনে একবার অর্ডার)</option>
                    <option value="0" <?= $curBlock === 0 ? 'selected' : '' ?>>বন্ধ (আনলিমিটেড অর্ডার)</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">হিরো হেডলাইন (সংক্ষিপ্ত ও আকর্ষণীয়) *</label>
                <input type="text" name="hero_headline" required value="<?= htmlspecialchars($page['hero_headline'] ?? '') ?>" placeholder="রাজশাহীর ১০০% খাঁটি ও টাটকা খেজুরের রস" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">টপ ব্যাজ টেক্সট</label>
                <input type="text" name="badge_text" value="<?= htmlspecialchars($page['badge_text'] ?? '⭐ ৪.৯ | সরাসরি রাজশাহীর বাগান থেকে') ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-slate-700 mb-1">সাব-হেডলাইন (১-২ লাইন)</label>
                <textarea name="hero_subheadline" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"><?= htmlspecialchars($page['hero_subheadline'] ?? '') ?></textarea>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">অর্ডার বাটন টেক্সট</label>
                    <input type="text" name="cta_text" value="<?= htmlspecialchars($page['cta_text'] ?? 'এখনই অর্ডার করুন') ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
                </div>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" <?= (!$isEdit || !empty($page['is_active'])) ? 'checked' : '' ?> class="w-4 h-4 accent-emerald-600 rounded">
                    <span class="text-xs font-bold text-slate-700">পেজটি লাইভ (Active) রাখুন</span>
                </label>
            </div>
        </div>
    </div>

    <!-- 2. Hero Product Media: Multiple Images + YouTube/MP4 Video + Custom Thumbnail -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">২</span>
                প্রোডাক্ট ইমেজ গ্যালারি ও ভিডিও (ছবি ও ভিডিও দুটোই বা যেকোনো ১টি দিতে পারবেন)
            </h2>
            <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">যেকোনো সময় পরিবর্তন/মুছতে পারবেন</span>
        </div>

        <!-- Multi-Image Upload -->
        <div class="space-y-3">
            <label class="block text-xs font-bold text-slate-700">📸 প্রোডাক্টের একাধিক ছবি আপলোড করুন (গ্যালারি/স্লাইডার হিসেবে দেখাবে)</label>
            <div id="existing-hero-images" class="flex flex-wrap gap-3">
                <?php foreach ($heroImages as $hImg): ?>
                    <div class="relative group w-24 h-24 rounded-xl overflow-hidden border border-slate-200 bg-slate-50 hero-img-card">
                        <input type="hidden" name="existing_hero_images[]" value="<?= htmlspecialchars($hImg) ?>">
                        <img src="<?= htmlspecialchars($imgUrl($hImg)) ?>" class="w-full h-full object-cover" alt="">
                        <button type="button" onclick="this.closest('.hero-img-card').remove()" class="absolute top-1 right-1 w-6 h-6 rounded-full bg-rose-600 text-white text-xs font-bold flex items-center justify-center shadow cursor-pointer" title="ছবি মুছুন">✕</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <input type="file" name="hero_images_files[]" multiple accept="image/*" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 border border-dashed border-slate-300 rounded-xl p-2 bg-slate-50/50">
            </div>
            <p class="text-[11px] text-slate-500">💡 একসাথে একাধিক ছবি সিলেক্ট করতে পারেন (JPG/PNG/WebP)। পুরোনো ছবির উপরে ✕ ক্লিক করে যেকোনো সময় বাদ দিতে পারবেন।</p>
        </div>

        <!-- Hero Video (YouTube URL or MP4) + Custom Video Thumbnail -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
            <div class="space-y-2">
                <label class="block text-xs font-bold text-slate-700">🎬 প্রোডাক্ট ভিডিও লিংক (YouTube লিংক বা সরাসরি MP4 URL)</label>
                <input type="text" id="hero_video_url" name="hero_video_url" value="<?= htmlspecialchars($page['hero_video_url'] ?? '') ?>" placeholder="https://www.youtube.com/watch?v=... বা https://youtu.be/..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
                <p class="text-[11px] text-slate-500">YouTube (watch, youtu.be, shorts) লিংক দিলে অটো-প্লেয়ার ও থাম্বনেইল কাজ করবে। ভিডিও না চাইলে খালি রাখুন।</p>
            </div>
            <div class="space-y-2">
                <label class="block text-xs font-bold text-slate-700">🖼️ কাস্টম ভিডিও থাম্বনেইল (YouTube দিলেও নিজের থাম্বনেইল সেট করতে পারবেন)</label>
                <input type="hidden" name="existing_hero_video_thumbnail" value="<?= htmlspecialchars($page['hero_video_thumbnail'] ?? '') ?>">
                <?php if (!empty($page['hero_video_thumbnail'])): ?>
                    <div class="flex items-center gap-3 p-2 bg-slate-50 rounded-xl border border-slate-200">
                        <img src="<?= htmlspecialchars($imgUrl($page['hero_video_thumbnail'])) ?>" class="w-16 h-11 object-cover rounded-lg border border-slate-200" alt="">
                        <div class="flex-1 text-[11px] text-slate-600">বর্তমান কাস্টম থাম্বনেইল</div>
                        <label class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 cursor-pointer">
                            <input type="checkbox" name="remove_hero_video_thumbnail" value="1" class="accent-rose-600"> মুছুন
                        </label>
                    </div>
                <?php endif; ?>
                <input type="file" name="hero_video_thumbnail_file" accept="image/*" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 border border-slate-200 rounded-xl p-1.5">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">বাম ছবির ব্যাজ (যেমন: ✓ ১০০% খাঁটি)</label>
                <input type="text" name="hero_badge_left" value="<?= htmlspecialchars($page['hero_badge_left'] ?? '✓ ১০০% খাঁটি') ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">ডান ছবির ব্যাজ (যেমন: ৳১৫০ ছাড়)</label>
                <input type="text" name="hero_badge_right" value="<?= htmlspecialchars($page['hero_badge_right'] ?? '') ?>" placeholder="৳১৫০ ছাড়" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
        </div>
    </div>

    <!-- 3. Package Variants, Default Pre-Selection & Per-Variant Delivery Rules -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">৩</span>
                প্যাকেজ ভেরিয়েন্ট, ডিফল্ট সিলেকশন ও স্পেশাল ডেলিভারি চার্জ
            </h2>
            <div class="flex items-center gap-3">
                <select name="selection_mode" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs font-bold bg-slate-50">
                    <option value="single" <?= ($page['selection_mode'] ?? 'single') === 'single' ? 'selected' : '' ?>>🔘 সিঙ্গেল সিলেক্ট (রেডিও বাটন)</option>
                    <option value="multi" <?= ($page['selection_mode'] ?? '') === 'multi' ? 'selected' : '' ?>>☑️ মাল্টি-সিলেক্ট (একাধিক প্যাক)</option>
                </select>
                <button type="button" onclick="addVariantRow()" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                    + নতুন প্যাক যোগ করুন
                </button>
            </div>
        </div>

        <p class="text-xs text-slate-500">💡 যে প্যাকেজের ডেলিভারি চার্জ <strong>0</strong> দেবেন, সেটি সিলেক্ট করলে অটোমেটিক <span class="text-emerald-700 font-bold">"ফ্রি ডেলিভারি"</span> দেখাবে। যেটি ডিফল্ট (রেডিও) সিলেক্ট করবেন সেটি কাস্টমারের সামনে অটো-সিলেক্ট হয়ে থাকবে।</p>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="p-2.5 text-center">ডিফল্ট</th>
                        <th class="p-2.5">প্যাকেজ নাম *</th>
                        <th class="p-2.5">সাবটাইটেল</th>
                        <th class="p-2.5 w-20">বেস পরিমাণ</th>
                        <th class="p-2.5 w-24">অফার মূল্য (৳)</th>
                        <th class="p-2.5 w-24">আগের মূল্য (৳)</th>
                        <th class="p-2.5">অফার ব্যাজ</th>
                        <th class="p-2.5 w-24">জোন ১ চার্জ (৳)</th>
                        <th class="p-2.5 w-24">জোন ২ চার্জ (৳)</th>
                        <th class="p-2.5 text-center">মুছুন</th>
                    </tr>
                </thead>
                <tbody id="variants-tbody" class="divide-y divide-slate-100">
                    <?php foreach ($variants as $vIdx => $v): ?>
                    <tr class="variant-row">
                        <td class="p-2 text-center">
                            <input type="radio" name="variant_default_idx" value="<?= $vIdx ?>" <?= !empty($v['is_default']) ? 'checked' : '' ?> class="w-4 h-4 accent-emerald-600 cursor-pointer">
                        </td>
                        <td class="p-2"><input type="text" name="variant_label[<?= $vIdx ?>]" value="<?= htmlspecialchars($v['label'] ?? '') ?>" required class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-semibold min-w-[140px]"></td>
                        <td class="p-2"><input type="text" name="variant_subtitle[<?= $vIdx ?>]" value="<?= htmlspecialchars($v['subtitle'] ?? '') ?>" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 min-w-[110px]"></td>
                        <td class="p-2"><input type="number" step="0.01" name="variant_base_qty[<?= $vIdx ?>]" value="<?= htmlspecialchars((string)($v['base_qty'] ?? 1)) ?>" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-center"></td>
                        <td class="p-2"><input type="number" step="0.01" name="variant_price[<?= $vIdx ?>]" value="<?= htmlspecialchars((string)($v['price'] ?? 0)) ?>" required class="w-full px-2 py-1.5 rounded-lg border border-slate-300 font-bold text-emerald-700"></td>
                        <td class="p-2"><input type="number" step="0.01" name="variant_regular_price[<?= $vIdx ?>]" value="<?= htmlspecialchars((string)($v['regular_price'] ?? 0)) ?>" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-slate-500"></td>
                        <td class="p-2"><input type="text" name="variant_badge[<?= $vIdx ?>]" value="<?= htmlspecialchars($v['badge'] ?? '') ?>" placeholder="⭐ সেরা অফার" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 min-w-[110px]"></td>
                        <td class="p-2"><input type="number" step="1" min="0" name="variant_inside_fee[<?= $vIdx ?>]" value="<?= htmlspecialchars((string)($v['inside_fee'] ?? 0)) ?>" class="w-full px-2 py-1.5 rounded-lg border border-emerald-300 bg-emerald-50/40 font-bold text-center"></td>
                        <td class="p-2"><input type="number" step="1" min="0" name="variant_outside_fee[<?= $vIdx ?>]" value="<?= htmlspecialchars((string)($v['outside_fee'] ?? 0)) ?>" class="w-full px-2 py-1.5 rounded-lg border border-amber-300 bg-amber-50/40 font-bold text-center"></td>
                        <td class="p-2 text-center"><button type="button" onclick="this.closest('tr').remove()" class="text-rose-600 hover:bg-rose-50 px-2 py-1 rounded-lg font-bold cursor-pointer">✕</button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Delivery Zone Names -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
            <div class="p-3.5 rounded-xl bg-emerald-50/50 border border-emerald-200 space-y-2">
                <p class="text-xs font-extrabold text-emerald-800">📍 ডেলিভারি জোন ১ (যেমন: চাঁদপুর সদরের মধ্যে)</p>
                <div class="grid grid-cols-3 gap-2">
                    <input type="text" name="zone1_name" value="<?= htmlspecialchars($page['zone1_name'] ?? 'চাঁদপুর সদরের মধ্যে') ?>" placeholder="এলাকার নাম" class="col-span-2 px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold">
                    <input type="number" step="1" min="0" name="zone1_default_fee" value="<?= htmlspecialchars((string)($page['zone1_default_fee'] ?? 40)) ?>" placeholder="ডিফল্ট চার্জ" class="px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold">
                </div>
                <input type="text" name="zone1_subtitle" value="<?= htmlspecialchars($page['zone1_subtitle'] ?? 'সকালের মধ্যেই হোম ডেলিভারি') ?>" placeholder="ডেলিভারি সময় নোট" class="w-full px-2.5 py-1.5 rounded-lg border border-emerald-200 bg-white text-xs">
            </div>
            <div class="p-3.5 rounded-xl bg-amber-50/50 border border-amber-200 space-y-2">
                <p class="text-xs font-extrabold text-amber-900">🚚 ডেলিভারি জোন ২ (যেমন: চাঁদপুর সদরের বাহিরে)</p>
                <div class="grid grid-cols-3 gap-2">
                    <input type="text" name="zone2_name" value="<?= htmlspecialchars($page['zone2_name'] ?? 'চাঁদপুর সদরের বাহিরে') ?>" placeholder="এলাকার নাম" class="col-span-2 px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white text-xs font-bold">
                    <input type="number" step="1" min="0" name="zone2_default_fee" value="<?= htmlspecialchars((string)($page['zone2_default_fee'] ?? 80)) ?>" placeholder="ডিফল্ট চার্জ" class="px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white text-xs font-bold">
                </div>
                <input type="text" name="zone2_subtitle" value="<?= htmlspecialchars($page['zone2_subtitle'] ?? '২৪ ঘণ্টার মধ্যে ডেলিভারি') ?>" placeholder="ডেলিভারি সময় নোট" class="w-full px-2.5 py-1.5 rounded-lg border border-amber-200 bg-white text-xs">
            </div>
        </div>
    </div>

    <!-- 4. Cross-Sell / Extra Add-on Products (with Product Thumbnail Image) -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center text-xs">৪</span>
                ক্রস-সেল / অতিরিক্ত অ্যাড-অন প্রোডাক্ট (ছবিসহ দেখাবে)
            </h2>
            <button type="button" onclick="addCrossSellRow()" class="px-3 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold cursor-pointer">
                + ক্রস-সেল প্রোডাক্ট যোগ করুন
            </button>
        </div>

        <div id="cross-sells-container" class="space-y-3">
            <?php foreach ($crossSells as $cIdx => $cs): ?>
            <div class="cs-row p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">স্টোর প্রোডাক্ট (অপশনাল)</label>
                    <select name="cs_product_id[<?= $cIdx ?>]" onchange="onCrossSellProductChange(this)" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                        <option value="">-- কাস্টম আইটেম --</option>
                        <?php foreach ($products as $prod): ?>
                            <option value="<?= (int)$prod['id'] ?>" <?= (int)($cs['product_id'] ?? 0) === (int)$prod['id'] ? 'selected' : '' ?>><?= htmlspecialchars($prod['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">প্রোডাক্ট নাম</label>
                    <input type="text" name="cs_name[<?= $cIdx ?>]" value="<?= htmlspecialchars($cs['name'] ?? '') ?>" class="cs-name w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">অফার / আগের দাম (৳)</label>
                    <div class="flex gap-1.5">
                        <input type="number" step="0.01" name="cs_price[<?= $cIdx ?>]" value="<?= htmlspecialchars((string)($cs['price'] ?? 0)) ?>" placeholder="অফার" class="cs-price w-1/2 px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold">
                        <input type="number" step="0.01" name="cs_regular_price[<?= $cIdx ?>]" value="<?= htmlspecialchars((string)($cs['regular_price'] ?? 0)) ?>" placeholder="আগের" class="cs-reg w-1/2 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                    </div>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">প্রোডাক্ট ছবি (আপলোড/পরিবর্তন)</label>
                    <input type="hidden" name="cs_existing_image[<?= $cIdx ?>]" value="<?= htmlspecialchars($cs['image'] ?? '') ?>" class="cs-existing-img">
                    <div class="flex items-center gap-2">
                        <?php if (!empty($cs['image'])): ?>
                            <img src="<?= htmlspecialchars($imgUrl($cs['image'])) ?>" class="cs-preview w-9 h-9 rounded-lg object-cover border border-slate-200 shrink-0" alt="">
                        <?php else: ?>
                            <div class="cs-preview-placeholder w-9 h-9 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center text-sm shrink-0">🍯</div>
                        <?php endif; ?>
                        <input type="file" name="cs_image_file[<?= $cIdx ?>]" accept="image/*" class="w-full text-[11px] text-slate-600">
                    </div>
                </div>
                <div class="md:col-span-1 text-right">
                    <input type="hidden" name="cs_subtitle[<?= $cIdx ?>]" value="<?= htmlspecialchars($cs['subtitle'] ?? '') ?>">
                    <button type="button" onclick="this.closest('.cs-row').remove()" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 text-xs font-bold cursor-pointer">✕</button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 5. Compact Benefits Grid -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">৫</span>
                কেন আমাদের থেকে নেবেন? (৪টি সংক্ষিপ্ত পয়েন্ট — মোবাইলে ২×২ গ্রিড)
            </h2>
            <button type="button" onclick="addBenefitRow()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold cursor-pointer">+ পয়েন্ট যোগ করুন</button>
        </div>
        <div id="benefits-container" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <?php foreach ($benefits as $bIdx => $b): ?>
            <div class="benefit-row flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50/50">
                <input type="text" name="benefit_icon[<?= $bIdx ?>]" value="<?= htmlspecialchars($b['icon'] ?? '✅') ?>" class="w-12 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-center text-base">
                <input type="text" name="benefit_title[<?= $bIdx ?>]" value="<?= htmlspecialchars($b['title'] ?? '') ?>" placeholder="শিরোনাম" class="w-1/2 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold">
                <input type="text" name="benefit_desc[<?= $bIdx ?>]" value="<?= htmlspecialchars($b['desc'] ?? '') ?>" placeholder="ছোট বিবরণ" class="w-1/2 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                <button type="button" onclick="this.closest('.benefit-row').remove()" class="text-rose-600 px-2 py-1 font-bold cursor-pointer">✕</button>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 6. Customer Reviews: Photo + YouTube/MP4 Video + Custom Thumbnail (Any combination!) -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center text-xs">৬</span>
                কাস্টমার রিভিউ (ছবি ও YouTube/MP4 ভিডিও + কাস্টম থাম্বনেইল — যেকোনো ১টি বা দুটোই!)
            </h2>
            <button type="button" onclick="addReviewRow()" class="px-3 py-1.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold cursor-pointer">
                + নতুন রিভিউ যোগ করুন
            </button>
        </div>

        <div id="reviews-container" class="space-y-4">
            <?php foreach ($reviews as $rIdx => $rev): ?>
            <div class="review-row p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-extrabold text-purple-700">⭐ রিভিউ #<?= $rIdx + 1 ?></span>
                    <button type="button" onclick="this.closest('.review-row').remove()" class="text-xs font-bold text-rose-600 hover:bg-rose-50 px-2.5 py-1 rounded-lg cursor-pointer">✕ রিভিউ মুছুন</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <input type="text" name="review_name[<?= $rIdx ?>]" value="<?= htmlspecialchars($rev['name'] ?? '') ?>" placeholder="কাস্টমারের নাম" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold">
                    <input type="text" name="review_location[<?= $rIdx ?>]" value="<?= htmlspecialchars($rev['location'] ?? '') ?>" placeholder="এলাকা (যেমন: চাঁদপুর সদর)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
                    <select name="review_rating[<?= $rIdx ?>]" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold">
                        <?php for ($st = 5; $st >= 1; $st--): ?>
                            <option value="<?= $st ?>" <?= (int)($rev['rating'] ?? 5) === $st ? 'selected' : '' ?>><?= str_repeat('★', $st) ?> (<?= $st ?> স্টার)</option>
                        <?php endfor; ?>
                    </select>
                    <input type="text" name="review_video_url[<?= $rIdx ?>]" value="<?= htmlspecialchars($rev['video_url'] ?? '') ?>" placeholder="YouTube / MP4 ভিডিও লিংক (অপশনাল)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
                </div>
                <textarea name="review_text[<?= $rIdx ?>]" rows="2" placeholder="কাস্টমারের মতামত লিখুন..." class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs"><?= htmlspecialchars($rev['text'] ?? '') ?></textarea>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                    <!-- Review Photo -->
                    <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-2">
                        <label class="block text-[11px] font-bold text-slate-700">📸 রিভিউ ছবি (আপলোড / পরিবর্তন)</label>
                        <input type="hidden" name="review_existing_image[<?= $rIdx ?>]" value="<?= htmlspecialchars($rev['image'] ?? '') ?>">
                        <?php if (!empty($rev['image'])): ?>
                            <div class="flex items-center gap-2.5">
                                <img src="<?= htmlspecialchars($imgUrl($rev['image'])) ?>" class="w-14 h-14 rounded-lg object-cover border border-slate-200" alt="">
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer flex items-center gap-1">
                                    <input type="checkbox" name="review_remove_image[<?= $rIdx ?>]" value="1" class="accent-rose-600"> এই ছবি মুছুন
                                </label>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="review_image_file[<?= $rIdx ?>]" accept="image/*" class="w-full text-[11px] text-slate-600">
                    </div>

                    <!-- Review Custom Video Thumbnail -->
                    <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-2">
                        <label class="block text-[11px] font-bold text-slate-700">🎞️ রিভিউ ভিডিওর কাস্টম থাম্বনেইল (YouTube দিলেও কাস্টম সেট করা যাবে)</label>
                        <input type="hidden" name="review_existing_video_thumb[<?= $rIdx ?>]" value="<?= htmlspecialchars($rev['video_thumbnail'] ?? '') ?>">
                        <?php if (!empty($rev['video_thumbnail'])): ?>
                            <div class="flex items-center gap-2.5">
                                <img src="<?= htmlspecialchars($imgUrl($rev['video_thumbnail'])) ?>" class="w-16 h-11 rounded-lg object-cover border border-slate-200" alt="">
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer flex items-center gap-1">
                                    <input type="checkbox" name="review_remove_video_thumb[<?= $rIdx ?>]" value="1" class="accent-rose-600"> থাম্বনেইল মুছুন
                                </label>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="review_video_thumb_file[<?= $rIdx ?>]" accept="image/*" class="w-full text-[11px] text-slate-600">
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 7. Thank You Page & Facebook Pixel Settings -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
            <span class="w-6 h-6 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center text-xs">৭</span>
            থ্যাঙ্ক ইউ পেজ ও ফেসবুক পিক্সেল (Meta Pixel + CAPI) সেটিংস
        </h2>

        <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200 text-xs text-indigo-900 space-y-1.5">
            <div class="font-extrabold flex items-center gap-2 flex-wrap">
                <span>🎯 অটোমেটিক ট্র্যাকিং সক্রিয় থাকবে:</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">PageView</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">ViewContent</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">AddToCart (স্ক্রল শুরুতে)</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">ScrollDepth</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">TimeOnPage (প্রতি ২০ সে.)</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">CartUpdated</span>
                <span class="px-2 py-0.5 rounded bg-white border border-indigo-200">InitiateCheckout (ফর্ম ভিজিবল হলে)</span>
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-200">Purchase (থ্যাঙ্ক ইউ পেজ + Server CAPI)</span>
            </div>
            <p class="text-[11px] text-indigo-700">
                গ্লোবাল পিক্সেল আইডি: <strong><?= $globalPixelId ? htmlspecialchars($globalPixelId) : 'সেট করা নেই (E-Commerce Marketing ট্যাবে সেট করুন)' ?></strong>
                • CAPI Token: <strong><?= $hasCapiToken ? '✅ যুক্ত আছে' : '⚠️ যুক্ত নেই' ?></strong>
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">থ্যাঙ্ক ইউ পেজের শিরোনাম</label>
                <input type="text" name="thank_you_title" value="<?= htmlspecialchars($page['thank_you_title'] ?? 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে!') ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">আলাদা Facebook Pixel ID (অপশনাল — খালি রাখলে গ্লোবাল পিক্সেল চলবে)</label>
                <input type="text" name="custom_pixel_id" value="<?= htmlspecialchars($page['custom_pixel_id'] ?? '') ?>" placeholder="যেমন: 123456789012345" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm font-mono">
            </div>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">থ্যাঙ্ক ইউ পেজের মেসেজ</label>
            <textarea name="thank_you_message" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"><?= htmlspecialchars($page['thank_you_message'] ?? 'আমাদের প্রতিনিধি খুব শীঘ্রই আপনাকে কল করে অর্ডার ও ডেলিভারি নিশ্চিত করবেন।') ?></textarea>
        </div>
        <div>
            <label class="block text-xs font-bold text-amber-900 mb-1">📢 থ্যাঙ্ক ইউ পেজের বিশেষ ডেলিভারি বার্তা (খালি রাখলে ডিফল্ট রাজশাহী রস ডেলিভারি বার্তা দেখাবে)</label>
            <textarea name="delivery_notice_text" rows="3" placeholder="যেহেতু আমরা সরাসরি রাজশাহী থেকে রস সংগ্রহ করে এনে ডেলিভারি করি, তাই আজ সন্ধ্যা ৬টার মধ্যে অর্ডার করলে পরদিন সকাল থেকে ডেলিভারি শুরু হবে..." class="w-full px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50/30 text-sm"><?= htmlspecialchars($page['delivery_notice_text'] ?? '') ?></textarea>
        </div>
    </div>

    <div class="flex justify-end gap-3">
        <a href="<?= $base ?>/admin/landing-pages" class="px-5 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-bold">বাতিল</a>
        <button type="submit" class="px-7 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-extrabold shadow-md cursor-pointer">
            💾 ল্যান্ডিং পেজ সেভ করুন
        </button>
    </div>
</form>

<script>
const LP_BASE = <?= json_encode($base) ?>;
const LP_PRODUCTS = <?= json_encode($productsListJson, JSON_UNESCAPED_UNICODE) ?>;

let variantIdxCounter = <?= count($variants) + 1 ?>;
let csIdxCounter      = <?= count($crossSells) + 1 ?>;
let benefitIdxCounter = <?= count($benefits) + 1 ?>;
let reviewIdxCounter  = <?= count($reviews) + 1 ?>;

function addVariantRow(v) {
    v = v || { label: '', subtitle: '', base_qty: 1, price: '', regular_price: '', badge: '', is_default: false, inside_fee: 40, outside_fee: 80 };
    const idx = variantIdxCounter++;
    const tr = document.createElement('tr');
    tr.className = 'variant-row';
    tr.innerHTML = `
        <td class="p-2 text-center"><input type="radio" name="variant_default_idx" value="${idx}" ${v.is_default ? 'checked' : ''} class="w-4 h-4 accent-emerald-600 cursor-pointer"></td>
        <td class="p-2"><input type="text" name="variant_label[${idx}]" value="${escapeAttr(v.label)}" required class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-semibold min-w-[140px]"></td>
        <td class="p-2"><input type="text" name="variant_subtitle[${idx}]" value="${escapeAttr(v.subtitle)}" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 min-w-[110px]"></td>
        <td class="p-2"><input type="number" step="0.01" name="variant_base_qty[${idx}]" value="${v.base_qty ?? 1}" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-center"></td>
        <td class="p-2"><input type="number" step="0.01" name="variant_price[${idx}]" value="${v.price ?? ''}" required class="w-full px-2 py-1.5 rounded-lg border border-slate-300 font-bold text-emerald-700"></td>
        <td class="p-2"><input type="number" step="0.01" name="variant_regular_price[${idx}]" value="${v.regular_price ?? ''}" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-slate-500"></td>
        <td class="p-2"><input type="text" name="variant_badge[${idx}]" value="${escapeAttr(v.badge)}" placeholder="⭐ সেরা অফার" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 min-w-[110px]"></td>
        <td class="p-2"><input type="number" step="1" min="0" name="variant_inside_fee[${idx}]" value="${v.inside_fee ?? 40}" class="w-full px-2 py-1.5 rounded-lg border border-emerald-300 bg-emerald-50/40 font-bold text-center"></td>
        <td class="p-2"><input type="number" step="1" min="0" name="variant_outside_fee[${idx}]" value="${v.outside_fee ?? 80}" class="w-full px-2 py-1.5 rounded-lg border border-amber-300 bg-amber-50/40 font-bold text-center"></td>
        <td class="p-2 text-center"><button type="button" onclick="this.closest('tr').remove()" class="text-rose-600 hover:bg-rose-50 px-2 py-1 rounded-lg font-bold cursor-pointer">✕</button></td>
    `;
    document.getElementById('variants-tbody').appendChild(tr);
}

async function syncProductVariants() {
    const pid = document.getElementById('lp_product_id').value;
    if (!pid) {
        alert('প্রথমে তালিকা থেকে একটি প্রোডাক্ট সিলেক্ট করুন।');
        return;
    }
    try {
        const res = await fetch(`${LP_BASE}/admin/landing-pages/product-variants?product_id=${encodeURIComponent(pid)}`);
        const data = await res.json();
        if (data.status !== 'success') {
            alert(data.message || 'ভেরিয়েন্ট লোড করা যায়নি');
            return;
        }
        const tbody = document.getElementById('variants-tbody');
        tbody.innerHTML = '';
        (data.variants || []).forEach((v, i) => {
            if (i === 0 && !data.variants.some(x => x.is_default)) v.is_default = true;
            addVariantRow(v);
        });
        alert(`✅ "${data.product.name}" এর ${data.variants.length}টি ভেরিয়েন্ট লোড হয়েছে! এখন চাইলে স্পেশাল দাম ও ডেলিভারি চার্জ এডিট করতে পারবেন।`);
    } catch (e) {
        alert('ভেরিয়েন্ট সিঙ্ক করতে সমস্যা হয়েছে।');
    }
}

function addCrossSellRow() {
    const idx = csIdxCounter++;
    const optionsHtml = LP_PRODUCTS.map(p => `<option value="${p.id}">${escapeHtml(p.name)}</option>`).join('');
    const div = document.createElement('div');
    div.className = 'cs-row p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 grid grid-cols-1 md:grid-cols-12 gap-3 items-center';
    div.innerHTML = `
        <div class="md:col-span-3">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">স্টোর প্রোডাক্ট (অপশনাল)</label>
            <select name="cs_product_id[${idx}]" onchange="onCrossSellProductChange(this)" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                <option value="">-- কাস্টম আইটেম --</option>
                ${optionsHtml}
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">প্রোডাক্ট নাম</label>
            <input type="text" name="cs_name[${idx}]" value="" placeholder="যেমন: খেজুরের পাটালি গুড়" class="cs-name w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold">
        </div>
        <div class="md:col-span-2">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">অফার / আগের দাম (৳)</label>
            <div class="flex gap-1.5">
                <input type="number" step="0.01" name="cs_price[${idx}]" value="" placeholder="অফার" class="cs-price w-1/2 px-2 py-1.5 rounded-lg border border-emerald-300 bg-white text-xs font-bold">
                <input type="number" step="0.01" name="cs_regular_price[${idx}]" value="" placeholder="আগের" class="cs-reg w-1/2 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
            </div>
        </div>
        <div class="md:col-span-3">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">প্রোডাক্ট ছবি</label>
            <input type="hidden" name="cs_existing_image[${idx}]" value="" class="cs-existing-img">
            <input type="file" name="cs_image_file[${idx}]" accept="image/*" class="w-full text-[11px] text-slate-600">
        </div>
        <div class="md:col-span-1 text-right">
            <input type="hidden" name="cs_subtitle[${idx}]" value="">
            <button type="button" onclick="this.closest('.cs-row').remove()" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 text-xs font-bold cursor-pointer">✕</button>
        </div>
    `;
    document.getElementById('cross-sells-container').appendChild(div);
}

function onCrossSellProductChange(sel) {
    const pid = parseInt(sel.value || '0', 10);
    if (!pid) return;
    const prod = LP_PRODUCTS.find(p => p.id === pid);
    if (!prod) return;
    const row = sel.closest('.cs-row');
    row.querySelector('.cs-name').value = prod.name;
    row.querySelector('.cs-price').value = prod.sell_price;
    row.querySelector('.cs-reg').value = prod.regular_price || Math.round(prod.sell_price * 1.15);
    row.querySelector('.cs-existing-img').value = prod.image_path || '';
}

function addBenefitRow() {
    const idx = benefitIdxCounter++;
    const div = document.createElement('div');
    div.className = 'benefit-row flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50/50';
    div.innerHTML = `
        <input type="text" name="benefit_icon[${idx}]" value="✅" class="w-12 px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-center text-base">
        <input type="text" name="benefit_title[${idx}]" value="" placeholder="শিরোনাম" class="w-1/2 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-bold">
        <input type="text" name="benefit_desc[${idx}]" value="" placeholder="ছোট বিবরণ" class="w-1/2 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
        <button type="button" onclick="this.closest('.benefit-row').remove()" class="text-rose-600 px-2 py-1 font-bold cursor-pointer">✕</button>
    `;
    document.getElementById('benefits-container').appendChild(div);
}

function addReviewRow() {
    const idx = reviewIdxCounter++;
    const div = document.createElement('div');
    div.className = 'review-row p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-3';
    div.innerHTML = `
        <div class="flex items-center justify-between">
            <span class="text-xs font-extrabold text-purple-700">⭐ নতুন রিভিউ</span>
            <button type="button" onclick="this.closest('.review-row').remove()" class="text-xs font-bold text-rose-600 hover:bg-rose-50 px-2.5 py-1 rounded-lg cursor-pointer">✕ মুছুন</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input type="text" name="review_name[${idx}]" placeholder="কাস্টমারের নাম" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold">
            <input type="text" name="review_location[${idx}]" placeholder="এলাকা (যেমন: চাঁদপুর সদর)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
            <select name="review_rating[${idx}]" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold">
                <option value="5">★★★★★ (5 স্টার)</option>
                <option value="4">★★★★ (4 স্টার)</option>
                <option value="3">★★★ (3 স্টার)</option>
            </select>
            <input type="text" name="review_video_url[${idx}]" placeholder="YouTube / MP4 ভিডিও লিংক (অপশনাল)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
        </div>
        <textarea name="review_text[${idx}]" rows="2" placeholder="কাস্টমারের মতামত লিখুন..." class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs"></textarea>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
            <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-1.5">
                <label class="block text-[11px] font-bold text-slate-700">📸 রিভিউ ছবি (অপশনাল)</label>
                <input type="hidden" name="review_existing_image[${idx}]" value="">
                <input type="file" name="review_image_file[${idx}]" accept="image/*" class="w-full text-[11px] text-slate-600">
            </div>
            <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-1.5">
                <label class="block text-[11px] font-bold text-slate-700">🎞️ ভিডিওর কাস্টম থাম্বনেইল (অপশনাল)</label>
                <input type="hidden" name="review_existing_video_thumb[${idx}]" value="">
                <input type="file" name="review_video_thumb_file[${idx}]" accept="image/*" class="w-full text-[11px] text-slate-600">
            </div>
        </div>
    `;
    document.getElementById('reviews-container').appendChild(div);
}

function escapeAttr(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}
function escapeHtml(s) {
    return escapeAttr(s);
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/admin.php';
?>
