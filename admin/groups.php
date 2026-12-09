<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $discount = (float) ($_POST['discount'] ?? 0);
        $comm = (float) ($_POST['affiliate_commission'] ?? 0);
        $minWd = (float) ($_POST['affiliate_min_withdrawal'] ?? 0);
        if ($name !== '') {
            $pdo->prepare('INSERT INTO user_groups (name, discount_percentage, affiliate_commission_percent, affiliate_min_withdrawal) VALUES (:n, :d, :c, :m)')
                ->execute([':n' => $name, ':d' => $discount, ':c' => $comm > 0 ? $comm : null, ':m' => $minWd > 0 ? $minWd : null]);
            logAdmin((int) $me['id'], 'create group ' . $name, 'user_groups');
            flash('success', 'Grup dibuat.');
        }
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $discount = (float) ($_POST['discount'] ?? 0);
        $comm = (float) ($_POST['affiliate_commission'] ?? 0);
        $minWd = (float) ($_POST['affiliate_min_withdrawal'] ?? 0);
        $pdo->prepare('UPDATE user_groups SET name = :n, discount_percentage = :d, affiliate_commission_percent = :c, affiliate_min_withdrawal = :m WHERE id = :id')
            ->execute([':n' => $name, ':d' => $discount, ':c' => $comm > 0 ? $comm : null, ':m' => $minWd > 0 ? $minWd : null, ':id' => $id]);
        logAdmin((int) $me['id'], 'update group #' . $id, 'user_groups', (string) $id);
        flash('success', 'Grup diperbarui.');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM user_groups WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete group #' . $id, 'user_groups', (string) $id);
        flash('success', 'Grup dihapus.');
    }

    redirect('/admin/groups.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = ' WHERE name LIKE :s';
    $params = [':s' => '%' . $search . '%'];
}
$stmt = $pdo->prepare('SELECT * FROM user_groups' . $where . ' ORDER BY id ASC');
$stmt->execute($params);
$groups = $stmt->fetchAll();

admin_header('Grup Pengguna');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari grup..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/groups.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="admin-card p-6">
        <h2 class="font-semibold mb-4">Buat Grup</h2>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <div><label class="block text-sm font-medium mb-1">Nama</label>
                <input type="text" name="name" required class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Diskon (%)</label>
                <input type="number" name="discount" value="0" step="0.5" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Komisi Afiliasi (%) <span class="text-slate-400 font-normal">(0 = pakai global)</span></label>
                <input type="number" name="affiliate_commission" value="0" step="0.5" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Min Pencairan Afiliasi (Rp) <span class="text-slate-400 font-normal">(0 = pakai global)</span></label>
                <input type="number" name="affiliate_min_withdrawal" value="0" step="1000" class="w-full admin-input"></div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        </form>
    </div>

    <div class="admin-card overflow-hidden overflow-x-auto table-scroll">
        <table class="w-full text-sm min-w-[760px]">
            <thead class="bg-slate-50 text-left text-slate-500">
                <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Diskon</th><th class="px-4 py-3">Komisi Afiliasi</th><th class="px-4 py-3">Min Cair</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($groups === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400"><?= $search !== '' ? 'Tidak ada grup yang cocok.' : 'Belum ada grup.' ?></td></tr><?php endif; ?>
                <?php foreach ($groups as $g): ?>
                <tr>
                    <td class="px-4 py-3 font-medium"><?= e($g['name']) ?></td>
                    <td class="px-4 py-3"><?= e($g['discount_percentage']) ?>%</td>
                    <td class="px-4 py-3"><?= $g['affiliate_commission_percent'] !== null ? e($g['affiliate_commission_percent']) . '%' : '<span class="admin-badge admin-badge-slate">Global</span>' ?></td>
                    <td class="px-4 py-3"><?= $g['affiliate_min_withdrawal'] !== null ? e(money((float) $g['affiliate_min_withdrawal'])) : '<span class="admin-badge admin-badge-slate">Global</span>' ?></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <button type="button" onclick="toggleEdit(<?= (int) $g['id'] ?>)" class="admin-btn-ghost text-xs">Edit</button>
                        <form method="post" class="inline" onsubmit="return confirm('Hapus grup ini?')">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                            <button class="admin-btn-danger text-xs">Hapus</button>
                        </form>
                    </td>
                </tr>
                <tr id="edit-row-<?= (int) $g['id'] ?>" class="hidden bg-slate-50/60">
                    <td colspan="5" class="px-4 py-4">
                        <form method="post" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end max-w-4xl">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Nama</label>
                                <input type="text" name="name" value="<?= e($g['name']) ?>" required class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Diskon (%)</label>
                                <input type="number" name="discount" value="<?= e($g['discount_percentage']) ?>" step="0.5" class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Komisi Afiliasi (%)</label>
                                <input type="number" name="affiliate_commission" value="<?= e($g['affiliate_commission_percent'] ?? 0) ?>" step="0.5" class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Min Cair (Rp)</label>
                                <input type="number" name="affiliate_min_withdrawal" value="<?= e($g['affiliate_min_withdrawal'] ?? 0) ?>" step="1000" class="w-full admin-input"></div>
                            <div class="md:col-span-2 lg:col-span-4 flex gap-2">
                                <button class="admin-btn-primary text-sm" style="background:var(--primary)">Simpan</button>
                                <button type="button" class="admin-btn-ghost text-sm" onclick="toggleEdit(<?= (int) $g['id'] ?>)">Batal</button>
                            </div>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
function toggleEdit(id){
    const el = document.getElementById('edit-row-' + id);
    if (el) el.classList.toggle('hidden');
}
</script>
<?php
admin_footer();