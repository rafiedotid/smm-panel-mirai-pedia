<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $slug = trim((string) ($_POST['slug'] ?? ''));
        $status = (int) ($_POST['status'] ?? 1);
        $sort = (int) ($_POST['sort'] ?? 0);
        $content = (string) ($_POST['content'] ?? '');
        $metaTitle = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDesc = trim((string) ($_POST['meta_desc'] ?? ''));

        if ($slug === '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $title) ?? '');
        }
        if ($slug === '' || $title === '') {
            flash('success', 'Judul dan slug wajib diisi.');
            redirect('/admin/pages.php');
        }

        if ($action === 'create') {
            $pdo->prepare('INSERT INTO pages (title, slug, content, meta_title, meta_desc, status, sort) VALUES (:t, :s, :c, :mt, :md, :st, :sort)')
                ->execute([':t' => $title, ':s' => $slug, ':c' => $content, ':mt' => $metaTitle, ':md' => $metaDesc, ':st' => $status, ':sort' => $sort]);
            logAdmin((int) $me['id'], 'create page ' . $slug, 'pages');
            flash('success', 'Halaman disimpan.');
        } else {
            $pdo->prepare('UPDATE pages SET title = :t, slug = :s, content = :c, meta_title = :mt, meta_desc = :md, status = :st, sort = :sort WHERE id = :id')
                ->execute([':t' => $title, ':s' => $slug, ':c' => $content, ':mt' => $metaTitle, ':md' => $metaDesc, ':st' => $status, ':sort' => $sort, ':id' => $id]);
            logAdmin((int) $me['id'], 'update page ' . $slug, 'pages', (string) $id);
            flash('success', 'Halaman diperbarui.');
        }
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM pages WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete page #' . $id, 'pages', (string) $id);
        flash('success', 'Halaman dihapus.');
    }

    redirect('/admin/pages.php');
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM pages WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch();
}

$pages = $pdo->query('SELECT * FROM pages ORDER BY sort ASC, id DESC LIMIT 200')->fetchAll();

admin_header('Halaman');
?>
<?php if ($editing !== false): ?>
<div class="admin-card p-6 mb-6">
    <h2 class="font-semibold mb-4"><?= $editing === null ? 'Buat Halaman' : 'Edit Halaman #' . (int) $editing['id'] ?></h2>
    <form method="post" class="space-y-4">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="<?= $editing === null ? 'create' : 'update' ?>">
        <?php if ($editing !== null): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
            <div><label class="block text-sm font-medium mb-1">Status</label>
                <select name="status" class="w-full admin-input">
                    <option value="1" <?= $editing && (int) $editing['status'] === 1 ? 'selected' : '' ?>>Publish</option>
                    <option value="0" <?= $editing && (int) $editing['status'] === 0 ? 'selected' : '' ?>>Draft</option>
                </select>
            </div>
            <div><label class="block text-sm font-medium mb-1">Urutan</label>
                <input type="number" name="sort" value="<?= $editing ? (int) $editing['sort'] : 0 ?>" class="w-full admin-input"></div>
        </div>
        <div><label class="block text-sm font-medium mb-1">Judul</label>
            <input type="text" name="title" value="<?= $editing ? e($editing['title']) : '' ?>" required class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Slug (opsional, otomatis dari judul)</label>
            <input type="text" name="slug" value="<?= $editing ? e($editing['slug']) : '' ?>" placeholder="cth: syarat-ketentuan, faq" class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Konten</label>
            <?php adminRichEditor('content', $editing ? (string) $editing['content'] : ''); ?>
            <p class="text-xs text-slate-400 mt-1.5">Gunakan tombol gambar untuk menyisipkan foto. Baris baru otomatis menjadi paragraf.</p></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium mb-1">Meta Title</label><input type="text" name="meta_title" value="<?= $editing ? e($editing['meta_title']) : '' ?>" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Meta Description</label><input type="text" name="meta_desc" value="<?= $editing ? e($editing['meta_desc']) : '' ?>" class="w-full admin-input"></div>
        </div>
        <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        <a href="/admin/pages.php" class="text-sm text-slate-500">Batal</a>
    </form>
</div>
<?php endif; ?>

<?php if ($editing === null): ?>
<div class="mb-6"><a href="/admin/pages.php?edit=new" class="admin-btn-primary text-sm font-semibold" style="background:var(--primary)">+ Buat Halaman</a></div>
<?php endif; ?>

<div class="admin-card overflow-hidden">
    <div class="table-scroll overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Judul</th><th class="px-4 py-3">Slug</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Link</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($pages === []): ?><tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada halaman.</td></tr><?php endif; ?>
            <?php foreach ($pages as $p): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $p['id'] ?></td>
                <td class="px-4 py-3 font-medium"><?= e($p['title']) ?></td>
                <td class="px-4 py-3 text-slate-500">/page.php?slug=<?= e($p['slug']) ?></td>
                <td class="px-4 py-3"><?= (int) $p['status'] === 1 ? '<span class="text-green-600">Publish</span>' : 'Draft' ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($p['created_at']) ?></td>
                <td class="px-4 py-3"><a href="/page.php?slug=<?= e($p['slug']) ?>" target="_blank" class="text-sky-500 underline text-xs">Buka</a></td>
                <td class="px-4 py-3 space-x-2 text-xs">
                    <a href="/admin/pages.php?edit=<?= (int) $p['id'] ?>" class="text-primary underline">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirm('Hapus?')">
                        <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button class="px-2 py-1 rounded-md bg-red-50 text-red-600 hover:bg-red-100 text-xs font-medium transition-colors">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php
admin_footer();
