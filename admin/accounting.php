<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$acct = new AccountingService();
$start = (string) ($_GET['start'] ?? '');
$end = (string) ($_GET['end'] ?? '');
$summary = $acct->summary($start !== '' ? $start . ' 00:00:00' : null, $end !== '' ? $end . ' 23:59:59' : null);

$pdo = Database::pdo();
$sql = 'SELECT * FROM accounting_ledgers';
$params = [];
if ($start !== '') { $sql .= ' WHERE created_at >= :s'; $params[':s'] = $start . ' 00:00:00'; }
if ($end !== '') { $sql .= ($params ? ' AND' : ' WHERE') . ' created_at <= :e'; $params[':e'] = $end . ' 23:59:59'; }
$sql .= ' ORDER BY id DESC LIMIT 300';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ledgers = $stmt->fetchAll();

admin_header('Akuntansi');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="date" name="start" value="<?= e($start) ?>" class="admin-input w-auto">
    <input type="date" name="end" value="<?= e($end) ?>" class="admin-input w-auto">
    <button class="admin-btn-primary" style="background:var(--primary)">Filter</button>
</form>

<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4 mb-8">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Deposit</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-lg font-black text-slate-800"><?= e(money($summary['deposit'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Order Revenue</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('trend', 'w-4 h-4') ?></div>
        </div>
        <div class="text-lg font-black text-slate-800"><?= e(money($summary['order_revenue'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Provider Cost</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('calc', 'w-4 h-4') ?></div>
        </div>
        <div class="text-lg font-black text-slate-800"><?= e(money($summary['provider_cost'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Refund</div>
            <div class="stat-icon bg-red-50 text-red-500"><?= icon('refresh', 'w-4 h-4') ?></div>
        </div>
        <div class="text-lg font-black text-red-500"><?= e(money($summary['refund'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Gross Profit</div>
            <div class="stat-icon" style="background:color-mix(in srgb,var(--primary) 10%,white);color:var(--primary)"><?= icon('chart', 'w-4 h-4') ?></div>
        </div>
        <div class="text-lg font-black" style="color:var(--primary)"><?= e(money($summary['gross_profit'])) ?></div>
    </div>
</div>

<div class="admin-card overflow-hidden">
    <div class="table-scroll overflow-x-auto">
    <table class="w-full text-sm min-w-[720px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Deskripsi</th><th class="px-4 py-3">Referensi</th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Tanggal</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($ledgers === []): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada ledger.</td></tr><?php endif; ?>
            <?php foreach ($ledgers as $l): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $l['id'] ?></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md text-xs font-medium bg-slate-100"><?= e($l['type']) ?></span></td>
                <td class="px-4 py-3"><?= e($l['description'] ?? '') ?></td>
                <td class="px-4 py-3 text-slate-400 text-xs"><?= e($l['reference_id'] ?? '-') ?></td>
                <td class="px-4 py-3 font-semibold <?= (float) $l['amount'] < 0 ? 'text-red-500' : 'text-green-600' ?>"><?= e(money($l['amount'])) ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($l['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
admin_footer();
?>

