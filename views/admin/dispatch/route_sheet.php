<?php
$base = $base ?? ((strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '');
$totalCod = 0;
foreach ($orders as $o) {
    $totalCod += (float)($o['total_amount'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>রুট ডেলিভারি শিট — <?= htmlspecialchars($route ? ($route['route_code'] . ' ' . $route['name']) : 'আন-অ্যাসাইন্ড') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>/css/output.css">
    <style>
        body { font-family: 'Hind Siliguri', sans-serif; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            @page { margin: 10mm; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 p-4 sm:p-6">
    <div class="max-w-4xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        <!-- Print Controls -->
        <div class="no-print flex items-center justify-between pb-3 border-b border-slate-100">
            <a href="<?= $base ?>/admin/dispatch" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← ডিসপ্যাচ বোর্ডে ফিরুন</a>
            <button type="button" onclick="window.print()" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs cursor-pointer">
                🖨️ রুট শিট প্রিন্ট করুন
            </button>
        </div>

        <!-- Sheet Header -->
        <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-slate-900 pb-4">
            <div>
                <h1 class="text-xl font-black text-slate-900"><?= htmlspecialchars($siteName) ?> — রাইডার রুট ডেলিভারি শিট</h1>
                <div class="text-sm font-extrabold text-indigo-800 mt-1">
                    🗺️ <?= htmlspecialchars($route ? ($route['route_code'] . ' — ' . $route['name']) : 'রুট নির্ধারিত নয়') ?>
                </div>
                <div class="text-xs text-slate-600 mt-0.5">
                    🛵 রাইডার: <strong><?= htmlspecialchars($route['rider_name'] ?? 'নির্ধারিত নয়') ?></strong>
                    <?php if (!empty($route['rider_phone'])): ?> (<?= htmlspecialchars($route['rider_phone']) ?>)<?php endif; ?>
                </div>
            </div>
            <div class="text-right text-xs space-y-1">
                <div>তারিখ: <strong><?= date('d M, Y • h:i A') ?></strong></div>
                <div>মোট পার্সেল: <strong class="text-base"><?= count($orders) ?> টি</strong></div>
                <div>মোট COD ক্যাশ: <strong class="text-base text-emerald-700">৳<?= number_format($totalCod, 0) ?></strong></div>
            </div>
        </div>

        <!-- Orders Table -->
        <table class="w-full text-left border-collapse text-xs border border-slate-300">
            <thead>
                <tr class="bg-slate-100 text-slate-800 font-bold">
                    <th class="border border-slate-300 p-2 w-10 text-center">ক্রঃ</th>
                    <th class="border border-slate-300 p-2 w-16">অর্ডার</th>
                    <th class="border border-slate-300 p-2">কাস্টমার, মোবাইল ও ঠিকানা</th>
                    <th class="border border-slate-300 p-2">পণ্য ও পরিমাণ</th>
                    <th class="border border-slate-300 p-2 w-24 text-right">ক্যাশ (৳)</th>
                    <th class="border border-slate-300 p-2 w-24 text-center">ডেলিভারি / নোট</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="6" class="border border-slate-300 p-6 text-center text-slate-400">এই রুটে বর্তমানে কোনো সক্রিয় অর্ডার নেই।</td></tr>
                <?php else: ?>
                    <?php foreach ($orders as $i => $o):
                        $addr = trim((string)($o['delivery_address'] ?: ($o['customer_address'] ?? '')));
                        $ph   = trim((string)($o['contact_number'] ?: ($o['customer_phone'] ?? '')));
                    ?>
                    <tr>
                        <td class="border border-slate-300 p-2 text-center font-bold"><?= $i + 1 ?></td>
                        <td class="border border-slate-300 p-2 font-mono font-bold">#<?= (int)$o['id'] ?></td>
                        <td class="border border-slate-300 p-2">
                            <div class="font-bold text-slate-900"><?= htmlspecialchars($o['customer_name'] ?? '') ?> — <span class="font-mono"><?= htmlspecialchars($ph) ?></span></div>
                            <div class="text-slate-700 mt-0.5"><?= htmlspecialchars($addr) ?></div>
                            <?php if (!empty($o['rider_note'])): ?>
                                <div class="text-[10px] text-slate-500 mt-0.5">নোট: <?= htmlspecialchars($o['rider_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="border border-slate-300 p-2"><?= htmlspecialchars($o['items_summary'] ?? '—') ?></td>
                        <td class="border border-slate-300 p-2 text-right font-black">৳<?= number_format((float)$o['total_amount'], 0) ?></td>
                        <td class="border border-slate-300 p-2 text-center text-slate-400">☐ ডেলিভারড</td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="bg-slate-50 font-black">
                    <td colspan="4" class="border border-slate-300 p-2.5 text-right">সর্বমোট কালেকশন (COD):</td>
                    <td class="border border-slate-300 p-2.5 text-right text-sm">৳<?= number_format($totalCod, 0) ?></td>
                    <td class="border border-slate-300 p-2.5"></td>
                </tr>
            </tfoot>
        </table>

        <!-- Signatures -->
        <div class="pt-10 grid grid-cols-2 gap-8 text-xs text-center">
            <div>
                <div class="border-t border-slate-400 pt-1.5 font-bold">রাইডারের স্বাক্ষর</div>
            </div>
            <div>
                <div class="border-t border-slate-400 pt-1.5 font-bold">ডিসপ্যাচ ম্যানেজারের স্বাক্ষর</div>
            </div>
        </div>
    </div>
</body>
</html>
