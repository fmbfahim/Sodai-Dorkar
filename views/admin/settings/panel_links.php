<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
$isHttps = \Core\Auth::isSecureRequest();
$origin = ($isHttps ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base;
$siteTitle = $siteTitle ?? 'Sohoz Sodai';

$panels = [
    [
        'id'          => 'delivery',
        'icon'        => '🛵',
        'badge'       => 'রাইডার / ডেলিভারি ম্যান (' . (int)($roleCounts['delivery_man'] ?? 0) . ' জন)',
        'color'       => 'emerald',
        'title'       => 'ডেলিভারি ম্যান প্যানেল (Delivery Rider App)',
        'desc'        => 'ডেলিভারি ম্যানকে এই লিংকটি পাঠান — ইউজারনেম/মোবাইল ও পাসওয়ার্ড দিয়ে লগইন করলেই সরাসরি তার ডেলিভারি ড্যাশবোর্ড ও রুট পার্সেল লিস্ট খুলে যাবে।',
        'login_url'   => $origin . '/login',
        'direct_url'  => $origin . '/delivery/dashboard',
        'manage_url'  => $base . '/admin/delivery-men',
        'manage_label'=> 'নতুন রাইডার অ্যাকাউন্ট তৈরি / পাসওয়ার্ড সেট করুন',
        'wa_text'     => "আসসালামু আলাইকুম! {$siteTitle} ডেলিভারি প্যানেলে লগইন করার লিংক:\n{$origin}/login\n\nআপনার ইউজারনেম/মোবাইল নম্বর ও পাসওয়ার্ড দিয়ে লগইন করুন।",
    ],
    [
        'id'          => 'agent',
        'icon'        => '🤝',
        'badge'       => 'ফিল্ড এজেন্ট (' . (int)($roleCounts['agent'] ?? 0) . ' জন)',
        'color'       => 'blue',
        'title'       => 'ফিল্ড সেলস এজেন্ট প্যানেল (Agent Portal)',
        'desc'        => 'ফিল্ড সেলস এজেন্ট বা অর্ডার কালেক্টররা এই লিংকে লগইন করে কাস্টমারের পক্ষে অর্ডার তৈরি ও কমিশন/অর্ডার ট্র্যাক করতে পারবেন।',
        'login_url'   => $origin . '/login',
        'direct_url'  => $origin . '/agent/dashboard',
        'manage_url'  => $base . '/admin/users',
        'manage_label'=> 'নতুন এজেন্ট অ্যাকাউন্ট ম্যানেজ করুন',
        'wa_text'     => "আসসালামু আলাইকুম! {$siteTitle} এজেন্ট প্যানেলে লগইন লিংক:\n{$origin}/login\n\nলগইন করলেই সরাসরি এজেন্ট ড্যাশবোর্ড খুলে যাবে।",
    ],
    [
        'id'          => 'admin_staff',
        'icon'        => '🛡️',
        'badge'       => 'অ্যাডমিন / ম্যানেজার / স্টাফ (' . (int)($roleCounts['staff'] ?? 0) . ' জন)',
        'color'       => 'indigo',
        'title'       => 'অ্যাডমিন, ম্যানেজার ও স্টাফ প্যানেল',
        'desc'        => 'সুপার অ্যাডমিন, ম্যানেজার, প্যাকেজিং ও অফিস স্টাফরা এই লিংকে লগইন করে তাঁদের অনুমতি অনুযায়ী ড্যাশবোর্ড ব্যবহার করবেন।',
        'login_url'   => $origin . '/login',
        'direct_url'  => $origin . '/admin/dashboard',
        'manage_url'  => $base . '/admin/users',
        'manage_label'=> 'স্টাফ/ম্যানেজার ইউজার ও পারমিশন সেট করুন',
        'wa_text'     => "{$siteTitle} অ্যাডমিন/স্টাফ লগইন লিংক:\n{$origin}/login",
    ],
    [
        'id'          => 'customer',
        'icon'        => '🛒',
        'badge'       => 'কাস্টমার লগইন ও রেজিস্ট্রেশন',
        'color'       => 'amber',
        'title'       => 'কাস্টমার লগইন ও নতুন অ্যাকাউন্ট রেজিস্ট্রেশন',
        'desc'        => 'ক্রেতাদের জন্য আলাদা লগইন ও রেজিস্ট্রেশন লিংক — এখান থেকে নতুন কাস্টমার রেজিস্ট্রেশন করতে ও নিজের অর্ডার হিস্ট্রি দেখতে পারবে।',
        'login_url'   => $origin . '/customer/login',
        'direct_url'  => $origin . '/customer/register',
        'direct_label'=> 'কাস্টমার রেজিস্ট্রেশন লিংক',
        'manage_url'  => $base . '/admin/customers',
        'manage_label'=> 'কাস্টমার লিস্ট দেখুন',
        'wa_text'     => "আসসালামু আলাইকুম! {$siteTitle}-এ লগইন ও অর্ডার করতে ভিজিট করুন:\nলগইন: {$origin}/customer/login\nরেজিস্ট্রেশন: {$origin}/customer/register",
    ],
];
?>

<div class="max-w-5xl mx-auto mb-16 space-y-6">
    <!-- Top Header -->
    <div class="flex flex-wrap justify-between items-center gap-3">
        <div>
            <h1 class="text-2xl font-bold text-secondary-900">প্যানেল লগইন ও রেজিস্ট্রেশন লিংক (Panel Links)</h1>
            <p class="text-secondary-500 text-xs mt-1">ডেলিভারি ম্যান, এজেন্ট, স্টাফ ও কাস্টমারদের লগইন/রেজিস্ট্রেশন লিংক এখান থেকে ১ ক্লিকে কপি করে বা হোয়াটসঅ্যাপে শেয়ার করুন।</p>
        </div>
    </div>

    <!-- Settings Sub-Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-secondary-200">
        <a href="<?= $base ?>/admin/settings"
           class="px-5 py-3 font-semibold text-sm transition-all border-b-2 flex items-center gap-2 text-secondary-500 border-transparent hover:text-secondary-800">
            <ion-icon name="settings-outline" class="text-lg"></ion-icon>
            সাধারণ সেটিংস (General)
        </a>
        <a href="<?= $base ?>/admin/settings/panel-links"
           class="px-5 py-3 font-bold text-sm transition-all border-b-2 flex items-center gap-2 text-indigo-600 border-indigo-600 bg-indigo-50/40 rounded-t-xl">
            <ion-icon name="link-outline" class="text-lg"></ion-icon>
            প্যানেল লগইন লিংক (Panel Links)
        </a>
        <a href="<?= $base ?>/admin/settings/units"
           class="px-5 py-3 font-semibold text-sm transition-all border-b-2 flex items-center gap-2 text-secondary-500 border-transparent hover:text-secondary-800">
            <ion-icon name="scale-outline" class="text-lg"></ion-icon>
            একক ও প্যাকেজিং অপশন (Units & Packaging)
        </a>
        <?php if (\Core\Auth::can('database_reset') || \Core\Auth::isAdmin()): ?>
        <a href="<?= $base ?>/admin/settings/cleanup"
           class="px-5 py-3 font-semibold text-sm transition-all border-b-2 flex items-center gap-2 text-red-500 border-transparent hover:text-red-700">
            <ion-icon name="trash-bin-outline" class="text-lg"></ion-icon>
            ডাটা ক্লিনআপ ও রিসেট (Data Reset)
        </a>
        <?php endif; ?>
    </div>

    <!-- Info Tip -->
    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900 flex items-start gap-3">
        <span class="text-xl shrink-0">💡</span>
        <div>
            <div class="font-extrabold">কীভাবে ডেলিভারি ম্যান বা স্টাফকে অ্যাক্সেস দেবেন?</div>
            <p class="mt-0.5 text-emerald-800 leading-relaxed">
                প্রথমে <strong>Delivery Men</strong> অথবা <strong>User Access Control</strong> পেজ থেকে তাঁর ইউজারনেম/মোবাইল নম্বর ও পাসওয়ার্ড তৈরি করে দিন। তারপর নিচের কার্ড থেকে <strong>"লিংক কপি"</strong> বা <strong>"হোয়াটসঅ্যাপে পাঠান"</strong> বাটনে ক্লিক করে তাঁকে লিংকটি দিয়ে দিন — লগইন করলেই সিস্টেম অটোমেটিক তাঁকে তাঁর নির্দিষ্ট প্যানেলে নিয়ে যাবে।
            </p>
        </div>
    </div>

    <!-- Panel Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($panels as $pn): ?>
        <div class="bg-white rounded-2xl border border-secondary-200 shadow-xs p-5 flex flex-col justify-between gap-4 hover:shadow-md transition">
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-2xl bg-slate-100 flex items-center justify-center text-2xl shrink-0"><?= $pn['icon'] ?></div>
                        <div>
                            <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-extrabold"><?= htmlspecialchars($pn['badge']) ?></span>
                            <h2 class="text-sm font-extrabold text-secondary-900 mt-0.5"><?= htmlspecialchars($pn['title']) ?></h2>
                        </div>
                    </div>
                </div>
                <p class="text-xs text-secondary-600 leading-relaxed"><?= htmlspecialchars($pn['desc']) ?></p>

                <!-- Primary Login URL -->
                <div class="space-y-2 pt-1">
                    <div>
                        <label class="block text-[10px] font-extrabold uppercase text-secondary-500 mb-1">লগইন ইউআরএল (Login URL)</label>
                        <div class="flex items-center gap-1.5">
                            <input type="text" readonly value="<?= htmlspecialchars($pn['login_url']) ?>" class="w-full px-3 py-2 rounded-xl border border-secondary-200 bg-secondary-50 text-xs font-mono text-secondary-800 select-all">
                            <button type="button" onclick="copyPanelUrl('<?= htmlspecialchars($pn['login_url'], ENT_QUOTES) ?>', this)" class="shrink-0 px-3 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold cursor-pointer transition">
                                📋 কপি
                            </button>
                        </div>
                    </div>

                    <!-- Secondary Direct / Registration URL -->
                    <div>
                        <label class="block text-[10px] font-extrabold uppercase text-secondary-500 mb-1"><?= htmlspecialchars($pn['direct_label'] ?? 'ডাইরেক্ট প্যানেল লিংক (Dashboard URL)') ?></label>
                        <div class="flex items-center gap-1.5">
                            <input type="text" readonly value="<?= htmlspecialchars($pn['direct_url']) ?>" class="w-full px-3 py-2 rounded-xl border border-secondary-200 bg-secondary-50 text-xs font-mono text-secondary-700 select-all">
                            <button type="button" onclick="copyPanelUrl('<?= htmlspecialchars($pn['direct_url'], ENT_QUOTES) ?>', this)" class="shrink-0 px-3 py-2 rounded-xl bg-secondary-800 hover:bg-secondary-900 text-white text-xs font-bold cursor-pointer transition">
                                📋 কপি
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Footer -->
            <div class="pt-3 border-t border-secondary-100 flex flex-wrap items-center justify-between gap-2">
                <a href="<?= htmlspecialchars($pn['manage_url']) ?>" class="text-xs font-bold text-primary-700 hover:underline">
                    ⚙️ <?= htmlspecialchars($pn['manage_label']) ?> →
                </a>
                <div class="flex items-center gap-1.5">
                    <a href="https://wa.me/?text=<?= rawurlencode($pn['wa_text']) ?>" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-xl bg-[#25D366] hover:bg-[#1ebe5d] text-white text-[11px] font-extrabold">
                        💬 হোয়াটসঅ্যাপে পাঠান
                    </a>
                    <a href="<?= htmlspecialchars($pn['login_url']) ?>" target="_blank" class="px-2.5 py-1.5 rounded-xl bg-secondary-100 hover:bg-secondary-200 text-secondary-700 text-[11px] font-bold">
                        ↗ খুলুন
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Active Landing Pages Quick Copy Section -->
    <?php if (!empty($landingPages)): ?>
    <div class="bg-white rounded-2xl border border-secondary-200 shadow-xs p-5 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-extrabold text-secondary-900">🚀 সক্রিয় ল্যান্ডিং পেজ লিংকসমূহ (FB Ads Funnels)</h2>
            <a href="<?= $base ?>/admin/landing-pages" class="text-xs font-bold text-primary-700 hover:underline">সবগুলো ম্যানেজ করুন →</a>
        </div>
        <div class="divide-y divide-secondary-100">
            <?php foreach ($landingPages as $lp):
                $lpFullUrl = $origin . '/lp/' . $lp['slug'];
            ?>
            <div class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div>
                    <span class="font-bold text-secondary-900"><?= htmlspecialchars($lp['title']) ?></span>
                    <span class="ml-2 font-mono text-secondary-500"><?= htmlspecialchars($lpFullUrl) ?></span>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="copyPanelUrl('<?= htmlspecialchars($lpFullUrl, ENT_QUOTES) ?>', this)" class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-bold cursor-pointer">📋 কপি</button>
                    <a href="<?= htmlspecialchars($lpFullUrl) ?>" target="_blank" class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 font-bold">👁️ দেখুন</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function copyPanelUrl(url, btn) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            const orig = btn.innerText;
            btn.innerText = '✅ কপি হয়েছে';
            setTimeout(() => { btn.innerText = orig; }, 1600);
        });
    } else {
        prompt('লিংকটি কপি করুন:', url);
    }
}
</script>
