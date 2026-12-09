<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

$filterType = (string) ($_GET['type'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        $type = (string) ($_POST['type'] ?? 'blog');
        $title = trim((string) ($_POST['title'] ?? ''));
        $slug = trim((string) ($_POST['slug'] ?? ''));
        $status = (int) ($_POST['status'] ?? 1);
        $content = (string) ($_POST['content'] ?? '');
        $metaTitle = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDesc = trim((string) ($_POST['meta_desc'] ?? ''));
        $showPopup = (int) ($_POST['show_popup'] ?? 0);
        $dismissHours = (int) ($_POST['popup_dismiss_hours'] ?? 6);

        if ($slug === '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $title));
        }
        if ($slug === '' || $title === '') {
            flash('success', 'Judul dan slug wajib diisi.');
            redirect('/admin/posts.php' . ($filterType !== '' ? '?type=' . $filterType : ''));
        }

        if ($action === 'create') {
            $pdo->prepare('INSERT INTO posts (type, title, slug, content, meta_title, meta_desc, status, show_popup, popup_dismiss_hours) VALUES (:t, :title, :s, :c, :mt, :md, :st, :sp, :dh)')
                ->execute([':t' => $type, ':title' => $title, ':s' => $slug, ':c' => $content, ':mt' => $metaTitle, ':md' => $metaDesc, ':st' => $status, ':sp' => $showPopup, ':dh' => $dismissHours]);
            logAdmin((int) $me['id'], 'create post ' . $slug, 'posts');
        } else {
            $pdo->prepare('UPDATE posts SET type = :t, title = :title, slug = :s, content = :c, meta_title = :mt, meta_desc = :md, status = :st, show_popup = :sp, popup_dismiss_hours = :dh WHERE id = :id')
                ->execute([':t' => $type, ':title' => $title, ':s' => $slug, ':c' => $content, ':mt' => $metaTitle, ':md' => $metaDesc, ':st' => $status, ':sp' => $showPopup, ':dh' => $dismissHours, ':id' => $id]);
            logAdmin((int) $me['id'], 'update post ' . $slug, 'posts', (string) $id);
        }
        flash('success', 'Artikel disimpan.');
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM posts WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete post #' . $id, 'posts', (string) $id);
        flash('success', 'Artikel dihapus.');
    }

    redirect('/admin/posts.php' . ($filterType !== '' ? '?type=' . $filterType : ''));
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch();
}

$where = '';
$params = [];
if ($filterType !== '' && in_array($filterType, ['blog', 'news'], true)) {
    $where = ' WHERE type = :t';
    $params[':t'] = $filterType;
}
$stmt = $pdo->prepare("SELECT * FROM posts$where ORDER BY id DESC LIMIT 100");
$stmt->execute($params);
$posts = $stmt->fetchAll();

admin_header('Blog & Berita');
?>
<?php if ($editing !== false): ?>
<div class="admin-card p-6 mb-6">
    <h2 class="font-semibold mb-4"><?= $editing === null ? 'Buat Artikel' : 'Edit Artikel #' . (int) $editing['id'] ?></h2>
    <form method="post" class="space-y-4">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="<?= $editing === null ? 'create' : 'update' ?>">
        <?php if ($editing !== null): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium mb-1">Tipe</label>
                <select name="type" class="w-full admin-input">
                    <option value="blog" <?= $editing && $editing['type'] === 'blog' ? 'selected' : '' ?>>Blog</option>
                    <option value="news" <?= $editing && $editing['type'] === 'news' ? 'selected' : '' ?>>Berita</option>
                </select>
            </div>
            <div><label class="block text-sm font-medium mb-1">Status</label>
                <select name="status" class="w-full admin-input">
                    <option value="1" <?= $editing && (int) $editing['status'] === 1 ? 'selected' : '' ?>>Publish</option>
                    <option value="0" <?= $editing && (int) $editing['status'] === 0 ? 'selected' : '' ?>>Draft</option>
                </select>
            </div>
        </div>
        <?php if ($editing === null || $editing['type'] === 'news'): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-blue-50 rounded-lg">
            <div><label class="block text-sm font-medium mb-1">Tampilkan Popup di Dashboard</label>
                <select name="show_popup" class="w-full admin-input">
                    <option value="1" <?= $editing && (int) $editing['show_popup'] === 1 ? 'selected' : '' ?>>Ya</option>
                    <option value="0" <?= $editing && (int) $editing['show_popup'] === 0 ? 'selected' : '' ?>>Tidak</option>
                </select>
            </div>
            <div><label class="block text-sm font-medium mb-1">Sembunyikan setelah (jam)</label>
                <input type="number" name="popup_dismiss_hours" value="<?= $editing ? (int) $editing['popup_dismiss_hours'] : 6 ?>" min="1" class="w-full admin-input"></div>
        </div>
        <?php endif; ?>
        <div><label class="block text-sm font-medium mb-1">Judul</label>
            <input type="text" name="title" value="<?= $editing ? e($editing['title']) : '' ?>" required class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Slug (opsional, otomatis dari judul)</label>
            <input type="text" name="slug" value="<?= $editing ? e($editing['slug']) : '' ?>" class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Konten</label>
            <?php adminRichEditor('content', $editing ? (string) $editing['content'] : ''); ?>
            <p class="text-xs text-slate-400 mt-1.5">Gunakan tombol gambar untuk menyisipkan foto. Baris baru otomatis menjadi paragraf.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium mb-1">Meta Title</label><input type="text" name="meta_title" value="<?= $editing ? e($editing['meta_title']) : '' ?>" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Meta Description</label><input type="text" name="meta_desc" value="<?= $editing ? e($editing['meta_desc']) : '' ?>" class="w-full admin-input"></div>
        </div>
        <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        <a href="/admin/posts.php<?= $filterType !== '' ? '?type=' . $filterType : '' ?>" class="text-sm text-slate-500">Batal</a>
    </form>
</div>
<?php endif; ?>

<?php if ($editing === null): ?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div class="flex flex-wrap gap-2">
        <a href="/admin/posts.php" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $filterType === '' ? 'text-white' : 'bg-slate-100 text-slate-600' ?>" style="<?= $filterType === '' ? 'background:var(--primary)' : '' ?>">Semua</a>
        <a href="/admin/posts.php?type=blog" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $filterType === 'blog' ? 'text-white' : 'bg-slate-100 text-slate-600' ?>" style="<?= $filterType === 'blog' ? 'background:var(--primary)' : '' ?>">Blog</a>
        <a href="/admin/posts.php?type=news" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $filterType === 'news' ? 'text-white' : 'bg-slate-100 text-slate-600' ?>" style="<?= $filterType === 'news' ? 'background:var(--primary)' : '' ?>">Berita</a>
    </div>
    <a href="/admin/posts.php?edit=new" class="admin-btn-primary text-sm font-semibold" style="background:var(--primary)">+ Buat Artikel</a>
</div>
<?php endif; ?>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Judul</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Popup</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($posts === []): ?><tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada artikel.</td></tr><?php endif; ?>
            <?php foreach ($posts as $p): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $p['id'] ?></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md text-xs font-medium <?= $p['type'] === 'news' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600' ?>"><?= e($p['type']) ?></span></td>
                <td class="px-4 py-3 font-medium"><?= e($p['title']) ?></td>
                <td class="px-4 py-3"><?= (int) $p['status'] === 1 ? '<span class="text-green-600">Publish</span>' : '<span class="text-slate-400">Draft</span>' ?></td>
                <td class="px-4 py-3"><?= (int) $p['show_popup'] === 1 ? '<span class="text-blue-600">Ya</span>' : '-' ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap"><?= e($p['created_at']) ?></td>
                <td class="px-4 py-3 space-x-2 text-xs whitespace-nowrap">
                    <a href="/admin/posts.php?edit=<?= (int) $p['id'] ?><?= $filterType !== '' ? '&type=' . $filterType : '' ?>" class="text-primary underline">Edit</a>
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
<?php
admin_footer();