<?php
$base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
ob_start();
?>

<div class="max-w-7xl mx-auto space-y-6">
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="<?= $base ?>/admin/landing-pages" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-700 font-bold">←</a>
            <div>
                <h1 class="text-xl font-extrabold text-slate-900">📞 কলব্যাক ও রি-অর্ডার রিকোয়েস্ট</h1>
                <p class="text-xs text-slate-500 mt-0.5">২৪–৪৮ ঘণ্টার মধ্যে পুনরায় অর্ডার করতে চাওয়া বা প্রশ্ন থাকা গ্রাহকদের তালিকা</p>
            </div>
        </div>
        <form method="GET" action="<?= $base ?>/admin/landing-pages/callbacks" class="flex items-center gap-2">
            <select name="lp_id" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold bg-white">
                <option value="">সব ল্যান্ডিং পেজ</option>
                <?php foreach ($pages as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= (int)$selectedLpId === (int)$p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <?php if (empty($callbacks)): ?>
            <div class="p-12 text-center text-xs text-slate-500">
                এখনো কোনো কলব্যাক বা রি-অর্ডার রিকোয়েস্ট আসেনি।
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                            <th class="px-4 py-3">সময়</th>
                            <th class="px-4 py-3">গ্রাহক ও মোবাইল</th>
                            <th class="px-4 py-3">ঠিকানা ও মেসেজ</th>
                            <th class="px-4 py-3">পেজ / আগের অর্ডার</th>
                            <th class="px-4 py-3 text-center">স্ট্যাটাস</th>
                            <th class="px-4 py-3 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($callbacks as $cb):
                            $phone = preg_replace('/[^0-9]/', '', (string)$cb['customer_phone']);
                            $wa = (strlen($phone) === 11 && str_starts_with($phone, '01')) ? ('88' . $phone) : $phone;
                            $st = $cb['status'] ?? 'pending';
                            $badge = $st === 'resolved' ? 'bg-emerald-100 text-emerald-800' : ($st === 'called' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-900');
                        ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]">
                                <?= date('d M, h:i A', strtotime($cb['created_at'])) ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-extrabold text-slate-900"><?= htmlspecialchars($cb['customer_name']) ?></div>
                                <div class="font-mono font-bold text-emerald-700 mt-0.5"><?= htmlspecialchars($cb['customer_phone']) ?></div>
                            </td>
                            <td class="px-4 py-3 max-w-xs">
                                <?php if (!empty($cb['customer_address'])): ?>
                                    <div class="text-slate-700 font-semibold">📍 <?= htmlspecialchars($cb['customer_address']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($cb['query_note'])): ?>
                                    <div class="text-slate-500 mt-0.5">💬 <?= htmlspecialchars($cb['query_note']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($cb['landing_page_title'] ?: ('/lp/' . $cb['slug'])) ?></div>
                                <?php if (!empty($cb['existing_order_id'])): ?>
                                    <a href="<?= $base ?>/admin/orders/show?id=<?= (int)$cb['existing_order_id'] ?>" class="text-indigo-700 font-bold underline">আগের অর্ডার #<?= (int)$cb['existing_order_id'] ?></a>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase <?= $badge ?>"><?= htmlspecialchars($st) ?></span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="tel:<?= htmlspecialchars($phone) ?>" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">📞 কল</a>
                                    <?php if ($wa): ?>
                                        <a href="https://wa.me/<?= htmlspecialchars($wa) ?>" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-[#25D366] text-white font-bold">💬 WA</a>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= $base ?>/admin/landing-pages/callbacks/status" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\Core\CSRF::token(), ENT_QUOTES) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$cb['id'] ?>">
                                        <input type="hidden" name="status" value="<?= $st === 'resolved' ? 'pending' : 'resolved' ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                                            <?= $st === 'resolved' ? 'পুনরায় পেন্ডিং' : '✓ সমাধান' ?>
                                        </button>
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

<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/admin.php';
?>
