<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'approve') {
        $stmt = $pdo->prepare('SELECT * FROM deposits WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $dep = $stmt->fetch();

        if ($dep === false) {
            flash('success', 'Deposit tidak ditemukan.');
        } elseif (strtolower((string) $dep['status']) === 'success') {
            flash('success', 'Deposit sudah berstatus Success.');
        } else {
            try {
                (new AccountingService())->creditDeposit((int) $dep['user_id'], (float) $dep['amount'], (string) $dep['id']);
                logAdmin((int) $me['id'], 'approve deposit #' . $id, 'deposits', (string) $id);
                flash('success', 'Deposit #' . $id . ' disetujui. Saldo dikreditkan.');
            } catch (Throwable $e) {
                flash('success', 'Gagal: ' . $e->getMessage());
            }
        }
    }

    if ($action === 'reject') {
        $pdo->prepare("UPDATE deposits SET status = 'Failed', raw_response = :raw WHERE id = :id")
            ->execute([':raw' => json_encode(['rejected_by_admin' => true]), ':id' => $id]);
        logAdmin((int) $me['id'], 'reject deposit #' . $id, 'deposits', (string) $id);
        flash('success', 'Deposit ditolak.');
    }

    redirect('/admin/deposits.php');
}

$status = (string) ($_GET['status'] ?? '');
$gateway = (string) ($_GET['gateway'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$start = (string) ($_GET['start'] ?? '');
$end = (string) ($_GET['end'] ?? '');

$where = ' WHERE 1 = 1';
$params = [];
if ($status !== '') { $where .= ' AND d.status = :s'; $params[':s'] = $status; }
if ($gateway !== '') { $where .= ' AND d.gateway = :g'; $params[':g'] = $gateway; }
if ($search !== '') {
    $where .= multiSearch($search, [['u.username', 'like'], ['d.unique_code', 'like'], ['d.transaction_id', 'like'], ['d.id', 'eq']], 'q', $params);
}
if ($start !== '') { $where .= ' AND d.created_at >= :start'; $params[':start'] = $start . ' 00:00:00'; }
if ($end !== '') { $where .= ' AND d.created_at <= :end'; $params[':end'] = $end . ' 23:59:59'; }

$from = 'FROM deposits d JOIN users u ON u.id = d.user_id';

$stmt = $pdo->prepare('SELECT COUNT(*) ' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) AS n,
    COALESCE(SUM(CASE WHEN d.status = \'Success\' THEN d.amount END), 0) AS success_amount,
    COALESCE(SUM(CASE WHEN d.status = \'Pending\' THEN d.amount END), 0) AS pending_amount,
    SUM(CASE WHEN d.status = \'Pending\' THEN 1 ELSE 0 END) AS pending_count
    ' . $from . $where);
$stmt->execute($params);
$sum = $stmt->fetch();

$pg = paginate($total, 25);
$stmt = $pdo->prepare('SELECT d.*, u.name, u.username ' . $from . $where . ' ORDER BY d.id DESC LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $pg['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$deposits = $stmt->fetchAll();

function adminDepositBadge(string $st): string
{
    $map = [
        'Success' => 'bg-green-50 text-green-700',
        'Pending' => 'bg-yellow-50 text-yellow-700',
        'Failed' => 'bg-red-50 text-red-700',
        'Expired' => 'bg-slate-200 text-slate-600',
        'Canceled' => 'bg-slate-200 text-slate-500',
    ];
    $c = $map[$st] ?? 'bg-slate-100 text-slate-600';
    return '<span class="px-2 py-0.5 rounded-md text-xs font-medium whitespace-nowrap ' . $c . '">' . e($st) . '</span>';
}

$statuses = ['Pending', 'Success', 'Failed', 'Expired'];

admin_header('Deposit');
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Transaksi (filter)</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('receipt', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format((int) $sum['n']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Masuk (Success)</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= e(money($sum['success_amount'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Pending</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('refresh', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-amber-500"><?= (int) $sum['pending_count'] ?> · <?= e(money($sum['pending_amount'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Sudah Disetujui</div>
            <div class="stat-icon" style="background:color-mix(in srgb,var(--primary) 10%,white);color:var(--primary)"><?= icon('check', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black" style="color:var(--primary)"><?= number_format((int) $sum['n'] - (int) $sum['pending_count']) ?></div>
    </div>
</div>

<div class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <a href="/admin/deposits.php" class="px-3 py-1.5 rounded-lg <?= $status === '' ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' ?>">Semua</a>
    <?php foreach ($statuses as $st): ?>
        <a href="/admin/deposits.php?status=<?= $st ?>" class="px-3 py-1.5 rounded-lg <?= $status === $st ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' ?>"><?= e($st) ?></a>
    <?php endforeach; ?>
</div>

<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari (pisahkan dgn koma untuk multi)..." class="admin-input max-w-xs">
    <select name="gateway" class="admin-input max-w-[12rem]">
        <option value="">Semua gateway</option>
        <?php foreach ($pdo->query('SELECT DISTINCT gateway FROM deposits ORDER BY gateway')->fetchAll() as $g): ?>
            <option value="<?= e($g['gateway']) ?>" <?= $gateway === $g['gateway'] ? 'selected' : '' ?>><?= e($g['gateway']) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="start" value="<?= e($start) ?>" class="admin-input w-auto">
    <input type="date" name="end" value="<?= e($end) ?>" class="admin-input w-auto">
    <button class="admin-btn-primary" style="background:var(--primary)">Filter</button>
    <a href="/admin/deposits.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[1000px]" data-multiselect="1">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr>
                <th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Gateway</th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Ref</th><th class="px-4 py-3">Metode</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($deposits === []): ?><tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">Tidak ada deposit.</td></tr><?php endif; ?>
            <?php foreach ($deposits as $d): ?>
            <tr>
                <td class="px-4 py-3" data-copy-key="id">#<?= (int) $d['id'] ?></td>
                <td class="px-4 py-3" data-copy-key="username">
                    <a href="/admin/users.php?search=<?= e($d['username']) ?>" class="text-primary"><?= e(userDisplayName($d)) ?></a>
                    <div class="text-[10px] text-slate-400">@<?= e($d['username']) ?></div>
                </td>
                <td class="px-4 py-3 text-slate-500" data-copy-key="gateway"><?= e($d['gateway']) ?></td>
                <td class="px-4 py-3">
                    <div class="font-semibold" data-copy-key="amount"><?= e(money($d['amount'])) ?></div>
                    <div class="text-[10px] text-slate-400">fee <?= e(money($d['fee'])) ?> · net <?= e(money($d['net_amount'])) ?></div>
                </td>
                <td class="px-4 py-3"><?= adminDepositBadge((string) $d['status']) ?></td>
                <td class="px-4 py-3 font-mono text-xs text-slate-500" data-copy-key="ref"><?= e($d['unique_code']) ?><?= $d['transaction_id'] !== null ? '<div class="text-slate-400">' . e($d['transaction_id']) . '</div>' : '' ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs"><?= e($d['payment_method'] ?? '-') ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap"><?= e($d['created_at']) ?></td>
                <td class="px-4 py-3 whitespace-nowrap space-x-2">
                    <button type="button" class="text-slate-500 underline text-xs" onclick="document.getElementById('dp-<?= (int) $d['id'] ?>').classList.toggle('hidden')">Detail</button>
                    <?php if (strtolower((string) $d['status']) !== 'success'): ?>
                        <form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="px-2.5 py-1.5 bg-green-50 text-green-700 rounded-lg text-xs font-semibold hover:bg-green-100 transition-colors">Setujui</button></form>
                        <form method="post" class="inline" onsubmit="return confirm('Tolak deposit ini?')"><?= Csrf::field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="px-2.5 py-1.5 bg-red-50 text-red-700 rounded-lg text-xs font-semibold hover:bg-red-100 transition-colors">Tolak</button></form>
                    <?php else: ?>
                        <span class="text-slate-400 text-xs">-</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr id="dp-<?= (int) $d['id'] ?>" class="hidden bg-slate-50">
                <td colspan="10" class="px-4 py-4 text-xs">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 max-w-4xl">
                        <div><span class="text-slate-400">ID unik</span><div class="font-mono mt-0.5"><?= e($d['unique_code']) ?></div></div>
                        <div><span class="text-slate-400">Transaction ID</span><div class="font-mono mt-0.5"><?= e($d['transaction_id'] ?? '-') ?></div></div>
                        <div><span class="text-slate-400">Metode / Kode</span><div class="mt-0.5"><?= e($d['payment_method'] ?? '-') ?> · <?= e($d['payment_code'] ?? '-') ?></div></div>
                        <div><span class="text-slate-400">VA / QR</span><div class="mt-0.5 break-all"><?= e($d['va_number'] ?? '-') ?><?= $d['qr_content'] !== null ? ' · (QR tersedia)' : '' ?></div></div>
                        <div><span class="text-slate-400">Dibuat / Dibayar / Kedaluwarsa</span><div class="mt-0.5"><?= e($d['created_at']) ?><br><?= e($d['paid_at'] ?? '-') ?><br><?= e($d['expired_at'] ?? '-') ?></div></div>
                        <div><span class="text-slate-400">Checkout URL</span><div class="mt-0.5 break-all text-primary"><?= $d['checkout_url'] !== null ? e($d['checkout_url']) : '-' ?></div></div>
                        <?php if ($d['raw_response'] !== null): ?>
                            <div class="md:col-span-3"><span class="text-slate-400">Raw response</span><pre class="mt-1 p-2 bg-slate-100 rounded-lg overflow-x-auto text-[11px]"><?= e($d['raw_response']) ?></pre></div>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php renderPagination($pg, '/admin/deposits.php'); ?>
<?php
admin_footer();
