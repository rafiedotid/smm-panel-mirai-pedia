<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$lbOrders = $pdo->query(
    "SELECT u.name, u.username, u.id AS uid, COUNT(*) AS total FROM orders o JOIN users u ON u.id = o.user_id
      WHERE o.status = 'completed' GROUP BY o.user_id ORDER BY total DESC LIMIT 20"
)->fetchAll();
$lbDeposits = $pdo->query(
    "SELECT u.name, u.username, u.id AS uid, COALESCE(SUM(d.amount),0) AS total FROM deposits d JOIN users u ON u.id = d.user_id
      WHERE d.status = 'Success' GROUP BY d.user_id ORDER BY total DESC LIMIT 20"
)->fetchAll();

function lbHighlight(int $uid, ?int $meUid): string
{
    return $meUid !== null && $uid === $meUid ? 'font-semibold text-primary' : '';
}

user_header('Leaderboard');
?>
<h1 class="text-2xl font-bold mb-6">Leaderboard</h1>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6">
        <div class="flex items-center gap-2 mb-4">
            <?= icon('package', 'w-5 h-5') ?>
            <h2 class="font-semibold">Order Completed Terbanyak</h2>
        </div>
        <?php if ($lbOrders === []): ?><p class="text-sm text-gray-400">Belum ada data.</p><?php else: ?>
        <ol class="space-y-3 text-sm">
            <?php foreach ($lbOrders as $i => $r): ?>
            <li class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold <?= $i < 3 ? 'bg-amber-100 text-amber-600' : 'bg-gray-100 text-gray-500' ?>"><?= $i + 1 ?></span>
                <span class="flex-1 truncate <?= lbHighlight((int) $r['uid'], (int) ($user['id'] ?? 0)) ?>"><?= e(userDisplayName($r)) ?></span>
                <span class="font-semibold"><?= number_format((int) $r['total']) ?> order</span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6">
        <div class="flex items-center gap-2 mb-4">
            <?= icon('coins', 'w-5 h-5') ?>
            <h2 class="font-semibold">Deposit Terbesar</h2>
        </div>
        <?php if ($lbDeposits === []): ?><p class="text-sm text-gray-400">Belum ada data.</p><?php else: ?>
        <ol class="space-y-3 text-sm">
            <?php foreach ($lbDeposits as $i => $r): ?>
            <li class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold <?= $i < 3 ? 'bg-amber-100 text-amber-600' : 'bg-gray-100 text-gray-500' ?>"><?= $i + 1 ?></span>
                <span class="flex-1 truncate <?= lbHighlight((int) $r['uid'], (int) ($user['id'] ?? 0)) ?>"><?= e(userDisplayName($r)) ?></span>
                <span class="font-semibold"><?= e(money((float) $r['total'])) ?></span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
</div>
<?php
user_footer();