<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$uid = (int) $user['id'];
$pdo = Database::pdo();

$type   = (string) ($_GET['type'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$offset  = ($page - 1) * $perPage;

$where  = ' WHERE user_id = :uid';
$params = [':uid' => $uid];
if ($type !== '' && in_array($type, ['deposit', 'order', 'refund', 'affiliate_commission', 'admin_adjustment'], true)) {
    $where .= ' AND type = :type';
    $params[':type'] = $type;
}
if ($search !== '') {
    $where .= ' AND (description LIKE :s OR reference_id LIKE :s2)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM balance_mutations$where");
$stmt->execute($params);
$count = (int) $stmt->fetchColumn();

$sql = "SELECT * FROM balance_mutations$where ORDER BY created_at DESC LIMIT :lim OFFSET :off";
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
    'admin_adjustment' => 'Penyesuaian',
];

$totalPages = (int) ceil($count / $perPage);

user_header('Mutasi Saldo');
?>
<h1 class="text-2xl font-bold mb-2">Mutasi Saldo</h1>
<p class="text-gray-500 text-sm mb-6">Riwayat pemasukan dan pengeluaran saldo akun Anda.</p>

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div class="flex flex-wrap gap-2">
        <a href="?" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $type === '' ? 'text-white' : 'bg-gray-100 text-gray-600' ?>" style="<?= $type === '' ? 'background:var(--primary)' : '' ?>">Semua</a>
        <?php foreach ($typeLabels as $k => $label): ?>
            <a href="?type=<?= $k ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $type === $k ? 'text-white' : 'bg-gray-100 text-gray-600' ?>" style="<?= $type === $k ? 'background:var(--primary)' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" class="flex gap-2 w-full sm:w-auto">
        <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= e($type) ?>"><?php endif; ?>
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari keterangan..." class="px-3 py-2 border rounded-lg text-sm flex-1 sm:w-48">
        <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shrink-0" style="background:var(--primary)">Cari</button>
    </form>
</div>

<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
    <div class="table-scroll">
    <table class="w-full text-sm min-w-[600px]">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3">Tipe</th>
                <th class="px-4 py-3">Saldo Awal</th>
                <th class="px-4 py-3">Jumlah</th>
                <th class="px-4 py-3">Saldo Akhir</th>
                <th class="px-4 py-3">Keterangan</th>
                <th class="px-4 py-3">Tanggal</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php if ($mutations === []): ?>
                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada mutasi.</td></tr>
            <?php endif; ?>
            <?php foreach ($mutations as $m): ?>
            <?php $isIn = (float) $m['amount'] > 0; ?>
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3">
                    <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded-full <?= $isIn ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                        <?= e($typeLabels[$m['type']] ?? $m['type']) ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-gray-500"><?= e(money((float) $m['balance_before'])) ?></td>
                <td class="px-4 py-3 font-semibold <?= $isIn ? 'text-green-600' : 'text-red-600' ?>">
                    <?= $isIn ? '+' : '' ?><?= e(money((float) $m['amount'])) ?>
                </td>
                <td class="px-4 py-3 text-gray-500"><?= e(money((float) $m['balance_after'])) ?></td>
                <td class="px-4 py-3 text-gray-500 max-w-xs truncate"><?= e((string) $m['description']) ?></td>
                <td class="px-4 py-3 text-gray-400 text-xs whitespace-nowrap"><?= e($m['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="flex justify-center gap-2 mt-6">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?page=<?= $i ?><?= $type !== '' ? '&type=' . $type : '' ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $i === $page ? 'text-white' : 'bg-gray-100 text-gray-600' ?>"
           style="<?= $i === $page ? 'background:var(--primary)' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php
user_footer();
