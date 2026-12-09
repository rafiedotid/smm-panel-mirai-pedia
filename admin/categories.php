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
        $slug = trim((string) ($_POST['slug'] ?? ''));
        if ($slug === '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $name));
        }
        if ($name !== '') {
            $pdo->prepare('INSERT INTO categories (name, slug, status, sort) VALUES (:n, :s, 1, 0)')
                ->execute([':n' => $name, ':s' => $slug]);
            logAdmin((int) $me['id'], 'create category ' . $name, 'categories');
            flash('success', 'Kategori dibuat.');
        }
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = trim((string) ($_POST['slug'] ?? ''));
        if ($slug === '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $name));
        }
        $status = isset($_POST['status']) ? 1 : 0;
        $pdo->prepare('UPDATE categories SET name = :n, slug = :s, status = :st WHERE id = :id')
            ->execute([':n' => $name, ':s' => $slug, ':st' => $status, ':id' => $id]);
        logAdmin((int) $me['id'], 'update category #' . $id, 'categories', (string) $id);
        flash('success', 'Kategori diperbarui.');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE services SET category_id = NULL WHERE category_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete category #' . $id, 'categories', (string) $id);
        flash('success', 'Kategori dihapus.');
    }

    redirect('/admin/categories.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = ' WHERE c.name LIKE :s OR c.slug LIKE :s2';
    $params = [':s' => '%' . $search . '%', ':s2' => '%' . $search . '%'];
}
$stmt = $pdo->prepare(
    'SELECT c.*, (SELECT COUNT(*) FROM services s WHERE s.category_id = c.id AND s.status = 1) AS total
       FROM categories c' . $where . ' ORDER BY c.sort ASC, c.id ASC'
);
$stmt->execute($params);
$categories = $stmt->fetchAll();

admin_header('Kategori');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari kategori..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/categories.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="admin-card p-6">
        <h2 class="font-semibold mb-4">Buat Kategori</h2>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <div><label class="block text-sm font-medium mb-1">Nama</label><input type="text" name="name" required class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Slug (opsional)</label><input type="text" name="slug" class="w-full admin-input"></div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        </form>
    </div>

    <div class="admin-card overflow-hidden overflow-x-auto table-scroll">
        <table class="w-full text-sm min-w-[680px]">
            <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Slug</th><th class="px-4 py-3">Layanan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($categories === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400"><?= $search !== '' ? 'Tidak ada kategori yang cocok.' : 'Belum ada kategori.' ?></td></tr><?php endif; ?>
                <?php foreach ($categories as $c): ?>
                <tr>
                    <td class="px-4 py-3 font-medium"><?= e($c['name']) ?></td>
                    <td class="px-4 py-3 text-slate-400 font-mono text-xs"><?= e($c['slug']) ?></td>
                    <td class="px-4 py-3"><?= (int) $c['total'] ?></td>
                    <td class="px-4 py-3"><?= (int) $c['status'] === 1 ? '<span class="admin-badge admin-badge-green">Aktif</span>' : '<span class="admin-badge admin-badge-red">Nonaktif</span>' ?></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <button type="button" onclick="toggleEdit(<?= (int) $c['id'] ?>)" class="admin-btn-ghost text-xs">Edit</button>
                        <form method="post" class="inline" onsubmit="return confirm('Hapus kategori ini?')">
                            <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="admin-btn-danger text-xs">Hapus</button>
                        </form>
                    </td>
                </tr>
                <tr id="edit-row-<?= (int) $c['id'] ?>" class="hidden bg-slate-50/60">
                    <td colspan="5" class="px-4 py-4">
                        <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end max-w-3xl">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Nama</label><input type="text" name="name" value="<?= e($c['name']) ?>" required class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Slug</label><input type="text" name="slug" value="<?= e($c['slug']) ?>" class="w-full admin-input"></div>
                            <div class="flex items-center gap-2 pb-1">
                                <label class="flex items-center gap-2 text-sm whitespace-nowrap"><input type="checkbox" name="status" <?= (int) $c['status'] === 1 ? 'checked' : '' ?> class="w-4 h-4"> Aktif</label>
                                <button class="admin-btn-primary text-sm" style="background:var(--primary)">Simpan</button>
                                <button type="button" class="admin-btn-ghost text-sm" onclick="toggleEdit(<?= (int) $c['id'] ?>)">Batal</button>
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