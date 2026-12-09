<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

// Aksi: ubah role/status/balance
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($id === (int) $me['id']) {
        flash('success', 'Tidak bisa mengubah akun sendiri di sini.');
        redirect('/admin/users.php');
    }

    if ($action === 'toggle_status') {
        $pdo->prepare('UPDATE users SET status = IF(status = 1, 0, 1) WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'toggle user status', 'users', (string) $id);
        flash('success', 'Status pengguna diubah.');
    }

    if ($action === 'set_role') {
        $role = (string) ($_POST['role'] ?? 'user');
        if (in_array($role, ['user', 'admin'], true)) {
            $pdo->prepare('UPDATE users SET role = :r WHERE id = :id')->execute([':r' => $role, ':id' => $id]);
            logAdmin((int) $me['id'], 'set user role ' . $role, 'users', (string) $id);
            flash('success', 'Role diubah.');
        }
    }

    if ($action === 'adjust_balance') {
        $amount = max(0, (float) ($_POST['amount'] ?? 0));
        $net = (($_POST['dir'] ?? 'add') === 'subtract') ? -$amount : $amount;
        if ($net == 0) {
            flash('success', 'Isi jumlah terlebih dahulu.');
            redirect('/admin/users.php');
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET balance = GREATEST(balance + :a, 0) WHERE id = :id')->execute([':a' => $net, ':id' => $id]);
            (new AccountingService())->record('adjustment', $net, 'Manual adjustment user #' . $id, (string) $id);
            $pdo->commit();
            logAdmin((int) $me['id'], ($net > 0 ? 'add' : 'subtract') . ' balance ' . abs($net), 'users', (string) $id);
            flash('success', 'Saldo ' . ($net > 0 ? 'ditambah' : 'dikurangi') . ' sebesar ' . money(abs($net)) . '.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('success', 'Gagal: ' . $e->getMessage());
        }
    }

    if ($action === 'reset_password') {
        $newPass = (string) ($_POST['new_password'] ?? '');
        if (strlen($newPass) >= 8) {
            $pdo->prepare('UPDATE users SET password_hash = :p WHERE id = :id')
                ->execute([':p' => password_hash($newPass, PASSWORD_DEFAULT), ':id' => $id]);
            logAdmin((int) $me['id'], 'reset user password', 'users', (string) $id);
            flash('success', 'Password pengguna direset.');
        } else {
            flash('success', 'Password minimal 8 karakter.');
        }
    }

    redirect('/admin/users.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$role = (string) ($_GET['role'] ?? '');

$where = ' WHERE 1 = 1';
$params = [];
if ($search !== '') {
    $where .= multiSearch($search, [['u.name', 'like'], ['u.username', 'like'], ['u.email', 'like'], ['u.id', 'eq']], 's', $params);
}
if ($role !== '') { $where .= ' AND u.role = :r'; $params[':r'] = $role; }

$from = 'FROM users u
    LEFT JOIN (SELECT user_id, COUNT(*) AS n, COALESCE(SUM(price), 0) AS spend, MAX(created_at) AS last_at FROM orders GROUP BY user_id) o ON o.user_id = u.id
    LEFT JOIN (SELECT user_id, COUNT(*) AS n_dep, COALESCE(SUM(CASE WHEN status = \'Success\' THEN amount END), 0) AS dep_amount FROM deposits GROUP BY user_id) d ON d.user_id = u.id';

$stmt = $pdo->prepare('SELECT COUNT(*) ' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(u.balance), 0) AS total_balance ' . $from . $where);
$stmt->execute($params);
$sum = $stmt->fetch();

$pg = paginate($total, 25);
$stmt = $pdo->prepare('SELECT u.*, COALESCE(o.n, 0) AS order_count, COALESCE(o.spend, 0) AS total_spend, o.last_at AS last_order_at, COALESCE(d.n_dep, 0) AS dep_count, COALESCE(d.dep_amount, 0) AS total_deposit ' . $from . $where . ' ORDER BY u.id DESC LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $pg['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

admin_header('Pengguna');
?>
<div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Pengguna (filter)</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('users', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format((int) $sum['n']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Saldo</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('wallet', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= e(money($sum['total_balance'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Admin</div>
            <div class="stat-icon" style="background:color-mix(in srgb,var(--primary) 10%,white);color:var(--primary)"><?= icon('user', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black" style="color:var(--primary)"><?= number_format((int) $pdo->query('SELECT COUNT(*) FROM users WHERE role = \'admin\'')->fetchColumn()) ?></div>
    </div>
</div>

<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari (pisahkan dgn koma untuk multi)..." class="admin-input max-w-xs">
    <select name="role" class="admin-input max-w-[10rem]">
        <option value="">Semua role</option>
        <option value="user" <?= $role === 'user' ? 'selected' : '' ?>>user</option>
        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>admin</option>
    </select>
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/users.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[1100px]" data-multiselect="1">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr>
                <th class="px-4 py-3">ID</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Username</th><th class="px-4 py-3">Email</th>
                <th class="px-4 py-3">Saldo</th><th class="px-4 py-3">Order</th><th class="px-4 py-3">Total Belanja</th><th class="px-4 py-3">Deposit</th><th class="px-4 py-3">Role</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Order Terakhir</th><th class="px-4 py-3">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($users === []): ?><tr><td colspan="12" class="px-4 py-8 text-center text-slate-400">Tidak ada pengguna.</td></tr><?php endif; ?>
            <?php foreach ($users as $u): ?>
            <tr>
                <td class="px-4 py-3" data-copy-key="id">#<?= (int) $u['id'] ?></td>
                <td class="px-4 py-3 font-medium" data-copy-key="name"><?= e(userDisplayName($u)) ?></td>
                <td class="px-4 py-3" data-copy-key="username"><?= e($u['username']) ?></td>
                <td class="px-4 py-3 text-slate-500" data-copy-key="email"><?= e($u['email']) ?></td>
                <td class="px-4 py-3 font-semibold" data-copy-key="balance"><?= e(money($u['balance'])) ?></td>
                <td class="px-4 py-3"><?= (int) $u['order_count'] ?></td>
                <td class="px-4 py-3"><?= e(money($u['total_spend'])) ?></td>
                <td class="px-4 py-3"><?= (int) $u['dep_count'] ?> · <?= e(money($u['total_deposit'])) ?></td>
                <td class="px-4 py-3"><?= $u['role'] === 'admin' ? '<span class="admin-badge admin-badge-blue">admin</span>' : '<span class="admin-badge admin-badge-slate">user</span>' ?></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md text-xs font-medium <?= (int) $u['status'] === 1 ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?>"><?= (int) $u['status'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                <td class="px-4 py-3 text-slate-500 text-xs"><?= e($u['last_order_at'] ?? '-') ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button type="button" class="admin-btn-ghost text-xs" onclick="toggleEdit(<?= (int) $u['id'] ?>)">Kelola</button>
                </td>
            </tr>
            <tr id="edit-row-<?= (int) $u['id'] ?>" class="hidden bg-slate-50/60">
                <td colspan="12" class="px-4 py-4">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 max-w-6xl">
                        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2">
                            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Saldo</div>
                            <form method="post" class="flex gap-2">
                                <?= Csrf::field() ?><input type="hidden" name="action" value="adjust_balance"><input type="hidden" name="dir" value="add"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="number" step="500" min="0" name="amount" placeholder="Jumlah" class="admin-input flex-1">
                                <button class="admin-btn-primary text-sm whitespace-nowrap" style="background:var(--primary)">+ Tambah</button>
                            </form>
                            <form method="post" class="flex gap-2">
                                <?= Csrf::field() ?><input type="hidden" name="action" value="adjust_balance"><input type="hidden" name="dir" value="subtract"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="number" step="500" min="0" name="amount" placeholder="Jumlah" class="admin-input flex-1">
                                <button class="admin-btn-danger text-sm whitespace-nowrap">− Kurangi</button>
                            </form>
                            <p class="text-xs text-slate-400">Saldo saat ini: <b class="text-slate-700"><?= e(money($u['balance'])) ?></b></p>
                        </div>
                        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Role &amp; Status</div>
                            <form method="post" class="flex gap-2 items-center">
                                <?= Csrf::field() ?><input type="hidden" name="action" value="set_role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <select name="role" class="admin-input flex-1">
                                    <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>user</option>
                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                </select>
                                <button class="admin-btn-primary text-sm" style="background:var(--primary)">Simpan</button>
                            </form>
                            <form method="post">
                                <?= Csrf::field() ?><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <?php if ((int) $u['status'] === 1): ?>
                                    <button class="admin-btn-danger w-full text-sm">Nonaktifkan</button>
                                <?php else: ?>
                                    <button class="w-full admin-btn-ghost text-sm text-green-600">Aktifkan</button>
                                <?php endif; ?>
                            </form>
                        </div>
                        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Keamanan</div>
                            <form method="post" class="flex gap-2 items-center">
                                <?= Csrf::field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="text" name="new_password" placeholder="Password baru (min 8)" class="admin-input flex-1">
                                <button class="admin-btn-ghost text-sm whitespace-nowrap">Reset</button>
                            </form>
                            <a href="/admin/api-keys.php?user=<?= (int) $u['id'] ?>" class="admin-btn-ghost w-full justify-center text-sm">Lihat API keys</a>
                            <button type="button" class="admin-btn-ghost w-full justify-center text-sm" onclick="toggleEdit(<?= (int) $u['id'] ?>)">Tutup</button>
                        </div>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php renderPagination($pg, '/admin/users.php'); ?>
<script>
function toggleEdit(id){
    const el = document.getElementById('edit-row-' + id);
    if (el) el.classList.toggle('hidden');
}
</script>
<?php
admin_footer();
