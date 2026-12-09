<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
admin_header('Mutasi Saldo');

$pdo = Database::pdo();

$userId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;
$type   = (string) ($_GET['type'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$start  = (string) ($_GET['start'] ?? '');
$end    = (string) ($_GET['end'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$offset  = ($page - 1) * $perPage;

$where  = ' WHERE 1 = 1';
$params = [];
if ($userId > 0) {
    $where .= ' AND m.user_id = :uid';
    $params[':uid'] = $userId;
}
if ($type !== '' && in_array($type, ['deposit', 'order', 'refund', 'affiliate_commission', 'deposit_bonus', 'admin_adjustment'], true)) {
    $where .= ' AND m.type = :type';
    $params[':type'] = $type;
}
if ($search !== '') {
    $where .= ' AND (m.description LIKE :s OR u.username LIKE :s2 OR u.name LIKE :s3)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
    $params[':s3'] = '%' . $search . '%';
}
if ($start !== '') {
    $where .= ' AND m.created_at >= :start';
    $params[':start'] = $start . ' 00:00:00';
}
if ($end !== '') {
    $where .= ' AND m.created_at <= :end';
    $params[':end'] = $end . ' 23:59:59';
}

$from = 'FROM balance_mutations m LEFT JOIN users u ON u.id = m.user_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from$where");
$stmt->execute($params);
$count = (int) $stmt->fetchColumn();

$sql = "SELECT m.*, u.name, u.username $from$where ORDER BY m.created_at DESC, m.id DESC LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$mutations = $stmt->fetchAll();

$typeLabels = [
    'deposit' => 'Deposit',
    'order' => 'Order',
    'refund' => 'Refund',
    'affiliate_commission' => 'Komisi Afiliasi',
    'deposit_bonus' => 'Bonus Deposit',
    'admin_adjustment' => 'Penyesuaian',
];

$totalPages = max(1, (int) ceil($count / $perPage));

// Ringkasan mengikuti filter yang sama (kecuali filter search biar akurat)
$sumStmt = $pdo->prepare("SELECT
    COUNT(*) AS total,
    COALESCE(SUM(CASE WHEN m.amount > 0 THEN m.amount END), 0) AS masuk,
    COALESCE(SUM(CASE WHEN m.amount < 0 THEN m.amount END), 0) AS keluar
    $from$where");
$sumStmt->execute($params);
$sum = $sumStmt->fetch();
$totalMutasi = (int) $sum['total'];
$totalMasuk = (float) $sum['masuk'];
$totalKeluar = (float) $sum['keluar'];
?>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Mutasi</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('coins', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format($totalMutasi) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Masuk</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('trend', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= e(money($totalMasuk)) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Keluar</div>
            <div class="stat-icon bg-red-50 text-red-500"><?= icon('trend', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-red-500"><?= e(money(abs($totalKeluar))) ?></div>
    </div>
</div>

<form method="get" class="filter-card flex flex-wrap items-center gap-2 text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari user / keterangan..." class="admin-input w-56">
    <input type="number" name="user_id" value="<?= $userId ?: '' ?>" placeholder="ID User" class="admin-input w-28">
    <select name="type" class="admin-input">
        <option value="">Semua Tipe</option>
        <?php foreach ($typeLabels as $k => $label): ?>
            <option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="start" value="<?= e($start) ?>" class="admin-input w-auto">
    <input type="date" name="end" value="<?= e($end) ?>" class="admin-input w-auto">
    <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Filter</button>
    <a href="/admin/mutations.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">User</th>
                <th class="px-4 py-3">Tipe</th>
                <th class="px-4 py-3">Saldo Awal</th>
                <th class="px-4 py-3">Jumlah</th>
                <th class="px-4 py-3">Saldo Akhir</th>
                <th class="px-4 py-3">Keterangan</th>
                <th class="px-4 py-3">Tanggal</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($mutations === []): ?>
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada mutasi.</td></tr>
            <?php endif; ?>
            <?php foreach ($mutations as $m): ?>
            <?php $isIn = (float) $m['amount'] > 0; ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 text-xs text-slate-400">#<?= (int) $m['id'] ?></td>
                <td class="px-4 py-3">
                    <a href="?user_id=<?= (int) $m['user_id'] ?>" class="font-medium hover:underline"><?= e(userDisplayName($m)) ?></a>
                    <div class="text-[10px] text-slate-400">@<?= e((string) $m['username']) ?> · #<?= (int) $m['user_id'] ?></div>
                </td>
                <td class="px-4 py-3">
                    <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded-full <?= $isIn ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?>">
                        <?= e($typeLabels[$m['type']] ?? $m['type']) ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-slate-500"><?= e(money((float) $m['balance_before'])) ?></td>
                <td class="px-4 py-3 font-semibold <?= $isIn ? 'text-green-600' : 'text-red-600' ?>">
                    <?= $isIn ? '+' : '' ?><?= e(money((float) $m['amount'])) ?>
                </td>
                <td class="px-4 py-3 text-slate-500"><?= e(money((float) $m['balance_after'])) ?></td>
                <td class="px-4 py-3 text-slate-500 max-w-xs truncate"><?= e((string) $m['description']) ?></td>
                <td class="px-4 py-3 text-slate-400 text-xs whitespace-nowrap"><?= e($m['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
<div class="flex justify-center gap-2 mt-6">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?page=<?= $i ?><?= $userId > 0 ? '&user_id=' . $userId : '' ?><?= $type !== '' ? '&type=' . $type : '' ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?><?= $start !== '' ? '&start=' . $start : '' ?><?= $end !== '' ? '&end=' . $end : '' ?>"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $i === $page ? 'text-white' : 'bg-slate-100 text-slate-600' ?>"
           style="<?= $i === $page ? 'background:var(--primary)' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php admin_footer();