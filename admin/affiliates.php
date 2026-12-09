<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'approve_withdrawal') {
        $stmt = $pdo->prepare('SELECT * FROM affiliate_withdrawals WHERE id = :id AND status = \'pending\'');
        $stmt->execute([':id' => $id]);
        $wd = $stmt->fetch();

        if ($wd !== false) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE affiliate_withdrawals SET status = 'paid' WHERE id = :id")
                    ->execute([':id' => $id]);
                $pdo->prepare('UPDATE users SET balance = balance + :a WHERE id = :uid')
                    ->execute([':a' => (float) $wd['amount'], ':uid' => (int) $wd['user_id']]);
                $pdo->prepare('UPDATE affiliates SET commission_paid = commission_paid + :a WHERE user_id = :uid')
                    ->execute([':a' => (float) $wd['amount'], ':uid' => (int) $wd['user_id']]);

                $acct = new AccountingService();
                $acct->record('affiliate_withdrawal', (float) $wd['amount'], 'Komisi afiliasi dibayarkan user #' . $wd['user_id'], (string) $id);

                $pdo->commit();
                logAdmin((int) $me['id'], 'approve affiliate withdrawal ' . $id, 'affiliate_withdrawals', (string) $id);
                flash('success', 'Pencairan komisi disetujui dan ditambahkan ke saldo user.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash('success', 'Gagal: ' . $e->getMessage());
            }
        } else {
            flash('success', 'Pencairan tidak ditemukan.');
        }
    }

    if ($action === 'reject_withdrawal') {
        $pdo->prepare("UPDATE affiliate_withdrawals SET status = 'rejected' WHERE id = :id")
            ->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'reject affiliate withdrawal ' . $id, 'affiliate_withdrawals', (string) $id);
        flash('success', 'Pencairan komisi ditolak.');
    }

    redirect('/admin/affiliates.php');
}

$totalAffiliates = (int) $pdo->query('SELECT COUNT(*) FROM affiliates WHERE referred_by IS NOT NULL')->fetchColumn();
$totalCommission = (float) $pdo->query('SELECT COALESCE(SUM(commission_earned), 0) FROM affiliates')->fetchColumn();
$pendingWithdrawals = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM affiliate_withdrawals WHERE status = 'pending'")->fetchColumn();

$totalAffiliates = (int) $pdo->query('SELECT COUNT(*) FROM affiliates WHERE referred_by IS NOT NULL')->fetchColumn();
$totalCommission = (float) $pdo->query('SELECT COALESCE(SUM(commission_earned), 0) FROM affiliates')->fetchColumn();
$pendingWithdrawals = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM affiliate_withdrawals WHERE status = 'pending'")->fetchColumn();

$affSearch = trim((string) ($_GET['aff_search'] ?? ''));
$affStatus = (string) ($_GET['aff_status'] ?? '');
$wdSearch = trim((string) ($_GET['wd_search'] ?? ''));
$wdStatus = (string) ($_GET['wd_status'] ?? '');

$affWhere = ' WHERE 1 = 1';
$affParams = [];
if ($affSearch !== '') {
    $affWhere .= multiSearch($affSearch, [['u.username', 'like'], ['u.email', 'like'], ['a.id', 'eq']], 'q', $affParams);
}
if ($affStatus !== '') { $affWhere .= ' AND (a.commission_earned - a.commission_paid) >= :min'; $affParams[':min'] = $affStatus === 'available' ? (float) setting('affiliate_min_withdrawal', 50000) : 0; }

$affFrom = 'FROM affiliates a JOIN users u ON u.id = a.user_id';
$affCountStmt = $pdo->prepare('SELECT COUNT(*) ' . $affFrom . $affWhere);
$affCountStmt->execute($affParams);
$affTotal = (int) $affCountStmt->fetchColumn();
$affPg = paginate($affTotal, 25);
$affStmt = $pdo->prepare('SELECT a.*, u.name, u.username, u.email, (SELECT COUNT(*) FROM affiliates x WHERE x.referred_by = a.user_id) AS total_refs, (a.commission_earned - a.commission_paid) AS available ' . $affFrom . $affWhere . ' ORDER BY a.commission_earned DESC LIMIT :lim OFFSET :off');
foreach ($affParams as $k => $v) { $affStmt->bindValue($k, $v); }
$affStmt->bindValue(':lim', $affPg['perPage'], PDO::PARAM_INT);
$affStmt->bindValue(':off', $affPg['offset'], PDO::PARAM_INT);
$affStmt->execute();
$affiliates = $affStmt->fetchAll();

$wdWhere = ' WHERE 1 = 1';
$wdParams = [];
if ($wdSearch !== '') {
    $wdWhere .= multiSearch($wdSearch, [['u.username', 'like'], ['w.id', 'eq']], 'q', $wdParams);
}
if ($wdStatus !== '') { $wdWhere .= ' AND w.status = :st'; $wdParams[':st'] = $wdStatus; }

$wdFrom = 'FROM affiliate_withdrawals w JOIN users u ON u.id = w.user_id';
$wdCountStmt = $pdo->prepare('SELECT COUNT(*) ' . $wdFrom . $wdWhere);
$wdCountStmt->execute($wdParams);
$wdTotal = (int) $wdCountStmt->fetchColumn();
$wdPg = paginate($wdTotal, 25);
$wdStmt = $pdo->prepare('SELECT w.*, u.name, u.username ' . $wdFrom . $wdWhere . ' ORDER BY w.id DESC LIMIT :lim OFFSET :off');
foreach ($wdParams as $k => $v) { $wdStmt->bindValue($k, $v); }
$wdStmt->bindValue(':lim', $wdPg['perPage'], PDO::PARAM_INT);
$wdStmt->bindValue(':off', $wdPg['offset'], PDO::PARAM_INT);
$wdStmt->execute();
$withdrawals = $wdStmt->fetchAll();

admin_header('Afiliasi');
?>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Afiliator</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('users', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= $totalAffiliates ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Komisi (Earned)</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('award', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= e(money($totalCommission)) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Pencairan Pending</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-amber-500"><?= e(money($pendingWithdrawals)) ?></div>
    </div>
</div>

<h2 class="font-semibold text-lg mb-3">Pencairan Komisi</h2>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="wd_search" value="<?= e($wdSearch) ?>" placeholder="Cari user / ID pencairan..." class="admin-input max-w-xs">
    <select name="wd_status" class="admin-input max-w-[10rem]">
        <option value="">Semua status</option>
        <option value="pending" <?= $wdStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="paid" <?= $wdStatus === 'paid' ? 'selected' : '' ?>>Paid</option>
        <option value="rejected" <?= $wdStatus === 'rejected' ? 'selected' : '' ?>>Rejected</option>
    </select>
    <button class="admin-btn-primary" style="background:var(--primary)">Filter</button>
    <a href="/admin/affiliates.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>
<div class="admin-card overflow-hidden overflow-x-auto table-scroll mb-8">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Aksi</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($withdrawals === []): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Tidak ada pencairan.</td></tr><?php endif; ?>
            <?php foreach ($withdrawals as $w): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $w['id'] ?></td>
                <td class="px-4 py-3">
                    <?= e(userDisplayName($w)) ?>
                    <div class="text-[10px] text-slate-400">@<?= e($w['username']) ?></div>
                </td>
                <td class="px-4 py-3 font-semibold"><?= e(money($w['amount'])) ?></td>
                <td class="px-4 py-3">
                    <span class="px-2 py-0.5 rounded-md text-xs font-medium <?= $w['status'] === 'paid' ? 'bg-green-50 text-green-700' : ($w['status'] === 'pending' ? 'bg-yellow-50 text-yellow-700' : 'bg-red-50 text-red-700') ?>"><?= e($w['status']) ?></span>
                </td>
                <td class="px-4 py-3 text-slate-500"><?= e($w['created_at']) ?></td>
                <td class="px-4 py-3">
                    <?php if ($w['status'] === 'pending'): ?>
                        <form method="post" class="inline">
                            <?= Csrf::field() ?><input type="hidden" name="action" value="approve_withdrawal"><input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                            <button class="px-2.5 py-1.5 bg-green-50 text-green-700 rounded-lg text-xs font-semibold hover:bg-green-100 transition-colors">Setujui</button>
                        </form>
                        <form method="post" class="inline">
                            <?= Csrf::field() ?><input type="hidden" name="action" value="reject_withdrawal"><input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                            <button class="px-2.5 py-1.5 bg-red-50 text-red-700 rounded-lg text-xs font-semibold hover:bg-red-100 transition-colors">Tolak</button>
                        </form>
                    <?php else: ?>
                        <span class="text-slate-400 text-xs">-</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php renderPagination($wdPg, '/admin/affiliates.php'); ?>

<h2 class="font-semibold text-lg mb-3">Daftar Afiliator</h2>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="aff_search" value="<?= e($affSearch) ?>" placeholder="Cari username / email..." class="admin-input max-w-xs">
    <select name="aff_status" class="admin-input max-w-[10rem]">
        <option value="">Semua status</option>
        <option value="available" <?= $affStatus === 'available' ? 'selected' : '' ?>>Tersedia (cair)</option>
        <option value="zero" <?= $affStatus === 'zero' ? 'selected' : '' ?>>Kosong</option>
    </select>
    <button class="admin-btn-primary" style="background:var(--primary)">Filter</button>
    <a href="/admin/affiliates.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>
<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr>
                <th class="px-4 py-3">User</th><th class="px-4 py-3">Referral</th><th class="px-4 py-3">Klik</th>
                <th class="px-4 py-3">Komisi Earned</th><th class="px-4 py-3">Komisi Dibayar</th><th class="px-4 py-3">Tersedia</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($affiliates === []): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada afiliator.</td></tr><?php endif; ?>
            <?php foreach ($affiliates as $a): ?>
            <tr>
                <td class="px-4 py-3">
                    <div class="font-medium"><?= e(userDisplayName($a)) ?></div>
                    <div class="text-xs text-slate-400">@<?= e($a['username']) ?> · <?= e($a['email']) ?></div>
                </td>
                <td class="px-4 py-3"><?= (int) $a['total_refs'] ?></td>
                <td class="px-4 py-3"><?= (int) $a['clicks'] ?></td>
                <td class="px-4 py-3 font-semibold"><?= e(money($a['commission_earned'])) ?></td>
                <td class="px-4 py-3"><?= e(money($a['commission_paid'])) ?></td>
                <td class="px-4 py-3"><?= e(money($a['available'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php renderPagination($affPg, '/admin/affiliates.php'); ?>
<?php
admin_footer();
