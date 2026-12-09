<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();

// Statistik dasbor melibatkan beberapa COUNT(*)/SUM() atas SELURUH tabel
// orders & deposits (mis. 'orders_all_rev'). Di tabel dengan jutaan baris,
// query semacam itu berat kalau dijalankan ulang setiap admin buka halaman
// ini. Di-cache 2 menit: cukup fresh untuk kebutuhan monitoring, tapi tidak
// membebani DB setiap request. Filter tanggal juga ditulis sebagai rentang
// (created_at >= ... AND < ...) bukan DATE(created_at) = ..., supaya index
// idx_orders_created / idx_deposits_created bisa dipakai (fungsi DATE()
// membungkus kolom membuat index tidak terpakai).
$stats = cacheRemember('admin_dashboard_stats', 120, function () use ($pdo) {
    $todayStart = date('Y-m-d 00:00:00');
    $tomorrowStart = date('Y-m-d 00:00:00', strtotime('+1 day'));

    $queries = [
        'users' => ['SELECT COUNT(*) FROM users', []],
        'orders' => ['SELECT COUNT(*) FROM orders', []],
        'orders_pending' => ["SELECT COUNT(*) FROM orders WHERE status IN ('pending','processing','in_progress','partial')", []],
        'deposits_pending' => ["SELECT COUNT(*) FROM deposits WHERE status = 'Pending'", []],
        'services' => ['SELECT COUNT(*) FROM services WHERE status = 1', []],
        'users_today' => ['SELECT COUNT(*) FROM users WHERE created_at >= :s AND created_at < :e', [':s' => $todayStart, ':e' => $tomorrowStart]],
        'orders_today' => ['SELECT COUNT(*) FROM orders WHERE created_at >= :s AND created_at < :e', [':s' => $todayStart, ':e' => $tomorrowStart]],
        'orders_today_rev' => ['SELECT COALESCE(SUM(price),0) FROM orders WHERE created_at >= :s AND created_at < :e', [':s' => $todayStart, ':e' => $tomorrowStart]],
        'orders_today_cost' => ['SELECT COALESCE(SUM(provider_cost),0) FROM orders WHERE created_at >= :s AND created_at < :e', [':s' => $todayStart, ':e' => $tomorrowStart]],
        'deposits_today' => ["SELECT COALESCE(SUM(amount),0) FROM deposits WHERE status = 'Success' AND created_at >= :s AND created_at < :e", [':s' => $todayStart, ':e' => $tomorrowStart]],
        'orders_all_rev' => ['SELECT COALESCE(SUM(price),0) FROM orders', []],
        'orders_all_cost' => ['SELECT COALESCE(SUM(provider_cost),0) FROM orders', []],
        'deposits_all' => ["SELECT COALESCE(SUM(amount),0) FROM deposits WHERE status = 'Success'", []],
    ];

    // Kunci yang berisi uang harus tetap float, bukan int, supaya money()
    // tidak kehilangan digit desimal (bug lama: semuanya di-cast (int)).
    $moneyKeys = ['orders_today_rev', 'orders_today_cost', 'deposits_today', 'orders_all_rev', 'orders_all_cost', 'deposits_all'];

    $result = [];
    foreach ($queries as $key => [$sql, $params]) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        $result[$key] = in_array($key, $moneyKeys, true) ? (float) $value : (int) $value;
    }
    return $result;
});

$recentOrders = $pdo->query('SELECT o.*, u.name, u.username FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 8')->fetchAll();
$recentDeposits = $pdo->query('SELECT d.*, u.name, u.username FROM deposits d JOIN users u ON u.id = d.user_id ORDER BY d.id DESC LIMIT 6')->fetchAll();

$days = cacheRemember('admin_dashboard_chart', 120, function () use ($pdo) {
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $days[date('Y-m-d', strtotime("-{$i} days"))] = ['label' => date('d/m', strtotime("-{$i} days")), 'rev' => 0, 'dep' => 0];
    }
    $rangeStart = date('Y-m-d 00:00:00', strtotime('-6 days'));

    $stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COALESCE(SUM(price),0) AS rev FROM orders WHERE created_at >= :s GROUP BY DATE(created_at)");
    $stmt->execute([':s' => $rangeStart]);
    foreach ($stmt as $r) {
        if (isset($days[$r['d']])) {
            $days[$r['d']]['rev'] = (float) $r['rev'];
        }
    }

    $stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COALESCE(SUM(amount),0) AS dep FROM deposits WHERE created_at >= :s AND status = 'Success' GROUP BY DATE(created_at)");
    $stmt->execute([':s' => $rangeStart]);
    foreach ($stmt as $r) {
        if (isset($days[$r['d']])) {
            $days[$r['d']]['dep'] = (float) $r['dep'];
        }
    }
    return $days;
});
$maxRev = max(1, max(array_column($days, 'rev')));
$maxDep = max(1, max(array_column($days, 'dep')));

function adminDashBadge(string $st): string
{
    $map = [
        'pending' => 'bg-yellow-50 text-yellow-700',
        'processing' => 'bg-blue-50 text-blue-700',
        'in_progress' => 'bg-cyan-50 text-cyan-700',
        'partial' => 'bg-indigo-50 text-indigo-700',
        'completed' => 'bg-green-50 text-green-700',
        'canceled' => 'bg-slate-200 text-slate-600',
    ];
    $c = $map[$st] ?? 'bg-slate-100 text-slate-600';
    return '<span class="px-2 py-0.5 rounded-md text-xs font-medium whitespace-nowrap ' . $c . '">' . e($st) . '</span>';
}

admin_header('Dasbor');
?>
<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Pengguna</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('users', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format($stats['users']) ?></div>
        <div class="text-xs text-emerald-600 mt-1 font-medium">+<?= $stats['users_today'] ?> hari ini</div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Order</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('cart', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format($stats['orders']) ?></div>
        <div class="text-xs text-emerald-600 mt-1 font-medium">+<?= $stats['orders_today'] ?> hari ini</div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Order Proses</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('refresh', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-amber-500"><?= number_format($stats['orders_pending']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Deposit Pending</div>
            <div class="stat-icon bg-blue-50 text-blue-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-blue-500"><?= number_format($stats['deposits_pending']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Layanan Aktif</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('layers', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= number_format($stats['services']) ?></div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-4 mb-8">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Deposit Masuk (semua)</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-xl font-black text-slate-800"><?= e(money($stats['deposits_all'])) ?></div>
        <div class="text-xs text-slate-400 mt-1">hari ini: <?= e(money($stats['deposits_today'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Order Revenue (semua)</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('trend', 'w-4 h-4') ?></div>
        </div>
        <div class="text-xl font-black text-slate-800"><?= e(money($stats['orders_all_rev'])) ?></div>
        <div class="text-xs text-slate-400 mt-1">hari ini: <?= e(money($stats['orders_today_rev'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Provider Cost (semua)</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('calc', 'w-4 h-4') ?></div>
        </div>
        <div class="text-xl font-black text-slate-800"><?= e(money($stats['orders_all_cost'])) ?></div>
        <div class="text-xs text-slate-400 mt-1">hari ini: <?= e(money($stats['orders_today_cost'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Gross Profit (semua)</div>
            <div class="stat-icon" style="background:color-mix(in srgb,var(--primary) 10%,white);color:var(--primary)"><?= icon('chart', 'w-4 h-4') ?></div>
        </div>
        <div class="text-xl font-black" style="color:var(--primary)"><?= e(money((float) $stats['orders_all_rev'] - (float) $stats['orders_all_cost'])) ?></div>
        <div class="text-xs text-slate-400 mt-1">hari ini: <?= e(money((float) $stats['orders_today_rev'] - (float) $stats['orders_today_cost'])) ?></div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-8">
    <div class="lg:col-span-2 admin-card p-6">
        <h2 class="font-bold mb-4">Revenue Order vs Deposit (7 hari terakhir)</h2>
        <div class="flex items-end gap-2 h-48">
            <?php foreach ($days as $d): ?>
                <div class="flex-1 flex flex-col items-center gap-1">
                    <div class="text-[10px] text-slate-400"><?= e(number_format($d['rev'] >= 1000000 ? $d['rev'] / 1000000 : $d['rev'] / 1000, $d['rev'] >= 1000000 ? 1 : 0)) ?><?= $d['rev'] >= 1000000 ? 'jt' : 'rb' ?></div>
                    <div class="w-full flex items-end justify-center gap-0.5" style="height:120px">
                        <div class="w-1/3 rounded-t" title="Revenue <?= e(money($d['rev'])) ?>" style="height:<?= e(round(($d['rev'] / $maxRev) * 100)) ?>%;background:var(--primary)"></div>
                        <div class="w-1/3 rounded-t bg-green-400" title="Deposit <?= e(money($d['dep'])) ?>" style="height:<?= e(round(($d['dep'] / $maxDep) * 100)) ?>%"></div>
                    </div>
                    <div class="text-[10px] text-slate-500"><?= e($d['label']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="flex gap-4 mt-2 text-xs text-slate-500">
            <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background:var(--primary)"></span> Revenue order</span>
            <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded bg-green-400"></span> Deposit (Success)</span>
        </div>
    </div>
    <div class="admin-card overflow-hidden">
        <div class="px-6 py-4 border-b font-bold">Deposit Terbaru</div>
        <?php if ($recentDeposits === []): ?>
            <div class="p-6 text-center text-slate-400 text-sm">Belum ada deposit.</div>
        <?php endif; ?>
        <?php foreach ($recentDeposits as $d): ?>
            <div class="px-6 py-3 flex items-center justify-between border-b border-slate-50">
                <div>
                    <div class="text-sm"><?= e(userDisplayName($d)) ?> <span class="text-[10px] text-slate-400">@<?= e($d['username']) ?></span></div>
                    <div class="text-xs text-slate-400"><?= e($d['gateway']) ?> · <?= e($d['status']) ?></div>
                </div>
                <div class="text-sm font-semibold text-green-600"><?= e(money($d['amount'])) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<h2 class="text-lg font-bold mb-4">Order Terbaru</h2>
<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Jml</th><th class="px-4 py-3">Harga</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Waktu</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($recentOrders === []): ?><tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada order.</td></tr><?php endif; ?>
            <?php foreach ($recentOrders as $o): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $o['id'] ?></td>
                <td class="px-4 py-3">
                    <?= e(userDisplayName($o)) ?>
                    <div class="text-[10px] text-slate-400">@<?= e($o['username']) ?></div>
                </td>
                <td class="px-4 py-3 text-slate-500 max-w-[200px] truncate"><?= e($o['target']) ?></td>
                <td class="px-4 py-3"><?= (int) $o['quantity'] ?></td>
                <td class="px-4 py-3"><?= e(money($o['price'])) ?></td>
                <td class="px-4 py-3"><?= adminDashBadge((string) $o['status']) ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs"><?= e($o['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<div class="mt-4 text-right">
    <a href="/admin/orders.php" class="text-sm text-primary underline">Lihat semua order &raquo;</a>
</div>
<?php
admin_footer();