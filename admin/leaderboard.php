<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();

$period = (string) ($_GET['period'] ?? 'this_month');
if (!in_array($period, ['this_month', 'last_month'], true)) {
    $period = 'this_month';
}

$periodLabel = $period === 'this_month' ? 'Bulan Ini' : 'Bulan Lalu';
$monthClause = $period === 'this_month'
    ? "o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND o.created_at < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')"
    : "o.created_at >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01') AND o.created_at < DATE_FORMAT(CURDATE(), '%Y-%m-01')";
$depositClause = $period === 'this_month'
    ? "d.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND d.created_at < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')"
    : "d.created_at >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01') AND d.created_at < DATE_FORMAT(CURDATE(), '%Y-%m-01')";

$lbOrders = $pdo->query(
    "SELECT u.name, u.username, COUNT(*) AS total FROM orders o JOIN users u ON u.id = o.user_id
      WHERE o.status = 'completed' AND $monthClause GROUP BY o.user_id, u.name, u.username ORDER BY total DESC LIMIT 20"
)->fetchAll();
$lbDeposits = $pdo->query(
    "SELECT u.name, u.username, COALESCE(SUM(d.amount),0) AS total FROM deposits d JOIN users u ON u.id = d.user_id
      WHERE d.status = 'Success' AND $depositClause GROUP BY d.user_id, u.name, u.username ORDER BY total DESC LIMIT 20"
)->fetchAll();

admin_header('Leaderboard');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="text-lg font-bold">Leaderboard</h2>
    <div class="flex gap-2 text-sm">
        <a href="/admin/leaderboard.php?period=this_month" class="px-3.5 py-1.5 rounded-lg font-medium <?= $period === 'this_month' ? 'text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' ?>" style="<?= $period === 'this_month' ? 'background:var(--primary)' : '' ?>">Bulan Ini</a>
        <a href="/admin/leaderboard.php?period=last_month" class="px-3.5 py-1.5 rounded-lg font-medium <?= $period === 'last_month' ? 'text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' ?>" style="<?= $period === 'last_month' ? 'background:var(--primary)' : '' ?>">Bulan Lalu</a>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="admin-card p-6">
        <h3 class="font-semibold mb-1">Order Completed Terbanyak</h3>
        <p class="text-xs text-slate-400 mb-4"><?= e($periodLabel) ?></p>
        <?php if ($lbOrders === []): ?><p class="text-sm text-slate-400">Belum ada data.</p><?php else: ?>
        <ol class="space-y-3 text-sm">
            <?php foreach ($lbOrders as $i => $r): ?>
            <li class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold <?= $i < 3 ? 'bg-amber-100 text-amber-600' : 'bg-slate-100 text-slate-500' ?>"><?= $i + 1 ?></span>
                <span class="flex-1 truncate"><?= e(userDisplayName($r)) ?> <span class="text-[10px] text-slate-400">@<?= e($r['username']) ?></span></span>
                <span class="font-semibold"><?= number_format((int) $r['total']) ?> order</span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
    <div class="admin-card p-6">
        <h3 class="font-semibold mb-1">Deposit Terbesar</h3>
        <p class="text-xs text-slate-400 mb-4"><?= e($periodLabel) ?></p>
        <?php if ($lbDeposits === []): ?><p class="text-sm text-slate-400">Belum ada data.</p><?php else: ?>
        <ol class="space-y-3 text-sm">
            <?php foreach ($lbDeposits as $i => $r): ?>
            <li class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold <?= $i < 3 ? 'bg-amber-100 text-amber-600' : 'bg-slate-100 text-slate-500' ?>"><?= $i + 1 ?></span>
                <span class="flex-1 truncate"><?= e(userDisplayName($r)) ?> <span class="text-[10px] text-slate-400">@<?= e($r['username']) ?></span></span>
                <span class="font-semibold"><?= e(money((float) $r['total'])) ?></span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
</div>
<?php
admin_footer();
