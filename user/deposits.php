<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $depositId = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM deposits WHERE id = :id AND user_id = :uid');
    $stmt->execute([':id' => $depositId, ':uid' => $user['id']]);
    $dep = $stmt->fetch();
    if ($dep !== false && $dep['status'] === 'Pending') {
        $pdo->prepare("UPDATE deposits SET status = 'Failed' WHERE id = :id")->execute([':id' => $depositId]);
        logUser((int) $user['id'], 'deposit #' . $depositId . ' dibatalkan');
        flash('success', 'Deposit #' . $depositId . ' dibatalkan.');
    } else {
        flash('success', 'Deposit tidak ditemukan atau sudah bukan Pending.');
    }
    redirect('/user/deposits.php');
}

$statusList = ['Pending', 'Success', 'Failed', 'Expired'];
$status  = (string) ($_GET['status'] ?? '');
$gateway = (string) ($_GET['gateway'] ?? '');
$search  = trim((string) ($_GET['search'] ?? ''));
$start   = (string) ($_GET['start'] ?? '');
$end     = (string) ($_GET['end'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$where  = ' WHERE user_id = :uid';
$params = [':uid' => $user['id']];
if ($status !== '' && in_array($status, $statusList, true)) {
    $where .= ' AND status = :status';
    $params[':status'] = $status;
}
if ($gateway !== '') {
    $where .= ' AND gateway = :gateway';
    $params[':gateway'] = $gateway;
}
if ($search !== '') {
    $where .= ' AND (id LIKE :s OR gateway LIKE :s2)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
}
if ($start !== '') {
    $where .= ' AND DATE(created_at) >= :start';
    $params[':start'] = $start;
}
if ($end !== '') {
    $where .= ' AND DATE(created_at) <= :end';
    $params[':end'] = $end;
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM deposits$where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM deposits WHERE user_id = :uid");
$stmt->execute([':uid' => $user['id']]);
$totalAll = (int) $stmt->fetchColumn();

$sql = "SELECT * FROM deposits$where ORDER BY id DESC LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$deposits = $stmt->fetchAll();

$gStmt = $pdo->prepare('SELECT DISTINCT gateway FROM deposits WHERE user_id = :uid ORDER BY gateway');
$gStmt->execute([':uid' => $user['id']]);
$gateways = $gStmt->fetchAll(PDO::FETCH_COLUMN);

$totalPages = max(1, (int) ceil($total / $perPage));

$qsf = http_build_query(array_filter(['search' => $search, 'gateway' => $gateway, 'start' => $start, 'end' => $end], static fn ($v) => $v !== ''));

function histBadge(string $status): string
{
    return match (strtolower($status)) {
        'success' => 'bg-green-100 text-green-700',
        'pending' => 'bg-yellow-100 text-yellow-700',
        'failed', 'expired' => 'bg-red-100 text-red-600',
        default => 'bg-gray-100 text-gray-500',
    };
}

user_header('Riwayat Deposit');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <h1 class="text-2xl font-bold">Riwayat Deposit</h1>
    <a href="/user/deposit.php" class="px-4 py-2 rounded-lg text-white text-sm font-semibold" style="background:var(--primary)">+ Deposit Baru</a>
</div>

<?php if ($totalAll === 0): ?>
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-12 text-center">
        <div class="text-4xl mb-3" style="color:var(--primary)"><?= icon('wallet', 'w-10 h-10') ?></div>
        <div class="font-semibold text-gray-600 mb-1">Belum ada deposit</div>
        <p class="text-sm text-gray-400 mb-4">Lakukan deposit pertama Anda untuk mulai menggunakan layanan.</p>
        <a href="/user/deposit.php" class="inline-block px-5 py-2.5 rounded-lg text-white text-sm font-semibold" style="background:var(--primary)">Deposit Sekarang</a>
    </div>
<?php else: ?>

<div class="flex flex-wrap gap-2 mb-4">
    <a href="/user/deposits.php<?= $qsf !== '' ? '?' . $qsf : '' ?>" class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap transition-all <?= $status === '' ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>" style="<?= $status === '' ? 'background:var(--primary)' : '' ?>">Semua</a>
    <?php foreach ($statusList as $st): ?>
        <a href="/user/deposits.php?status=<?= $st ?><?= $qsf !== '' ? '&' . $qsf : '' ?>" class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap transition-all <?= $status === $st ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>" style="<?= $status === $st ? 'background:var(--primary)' : '' ?>"><?= e($st) ?></a>
    <?php endforeach; ?>
</div>

<form method="get" class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-4 flex flex-wrap gap-2 items-center mb-6">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari ID atau metode..." class="px-3 py-2 border border-gray-300 rounded-lg text-sm flex-1 min-w-[160px]">
    <select name="gateway" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
        <option value="">Semua metode</option>
        <?php foreach ($gateways as $g): ?>
            <option value="<?= e($g) ?>" <?= $gateway === $g ? 'selected' : '' ?>><?= e($g) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="start" value="<?= e($start) ?>" class="px-3 py-2 border border-gray-300 rounded-lg text-sm w-auto">
    <input type="date" name="end" value="<?= e($end) ?>" class="px-3 py-2 border border-gray-300 rounded-lg text-sm w-auto">
    <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shrink-0" style="background:var(--primary)">Filter</button>
    <a href="/user/deposits.php" class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 ring-1 ring-gray-200 bg-white hover:bg-gray-50">Reset</a>
</form>

<?php if ($search !== '' || $status !== '' || $gateway !== '' || $start !== '' || $end !== ''): ?>
    <div class="mb-4 text-sm text-gray-500 bg-blue-50 border border-blue-100 px-4 py-2.5 rounded-lg flex items-center justify-between">
        <span>Menampilkan <b class="text-gray-800"><?= number_format($total) ?></b> hasil filter</span>
        <a href="/user/deposits.php" class="text-blue-600 font-bold hover:underline">Reset</a>
    </div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
    <div class="table-scroll">
    <table class="w-full text-sm min-w-[760px]" data-multiselect="1">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3" data-sort="text">ID</th>
                <th class="px-4 py-3" data-sort="text">Metode</th>
                <th class="px-4 py-3" data-sort="number">Jumlah</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3" data-sort="date">Tanggal</th>
                <th class="px-4 py-3 text-right"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php if ($deposits === []): ?>
                <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada deposit yang cocok dengan filter.</td></tr>
            <?php endif; ?>
            <?php foreach ($deposits as $d):
                $mStmt = $pdo->prepare('SELECT name FROM payment_methods WHERE code = :code LIMIT 1');
                $mStmt->execute([':code' => (string) $d['gateway']]);
                $methodName = $mStmt->fetchColumn() ?: ucfirst((string) $d['gateway']);
            ?>
            <tr class="hover:bg-gray-50 transition">
                <td class="px-4 py-3 font-medium" data-sort-value="<?= (int) $d['id'] ?>">#<?= (int) $d['id'] ?></td>
                <td class="px-4 py-3 text-gray-600"><?= e($methodName) ?></td>
                <td class="px-4 py-3 font-semibold" data-sort-value="<?= (float) $d['amount'] ?>"><?= e(money($d['amount'])) ?></td>
                <td class="px-4 py-3">
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= histBadge((string) $d['status']) ?>"><?= e($d['status']) ?></span>
                </td>
                <td class="px-4 py-3 text-gray-500" data-sort-value="<?= e($d['created_at']) ?>"><?= e($d['created_at']) ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="/user/deposit.php?view=<?= (int) $d['id'] ?>" class="text-xs font-medium inline-flex items-center gap-1" style="color:var(--primary)"><?= icon('eye', 'w-3.5 h-3.5') ?> Detail</a>
                    <?php if ($d['status'] === 'Pending'): ?>
                    <form method="post" class="inline">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <button class="text-xs text-red-500 underline ml-3" onclick="return confirm('Yakin batalkan deposit #<?= (int) $d['id'] ?>?')">Batalkan</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="flex justify-center gap-2 mt-6">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?page=<?= $i ?><?= $status !== '' ? '&status=' . $status : '' ?><?= $qsf !== '' ? '&' . $qsf : '' ?>"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $i === $page ? 'text-white' : 'bg-gray-100 text-gray-600' ?>"
           style="<?= $i === $page ? 'background:var(--primary)' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php endif; ?>
<?php
user_footer();
