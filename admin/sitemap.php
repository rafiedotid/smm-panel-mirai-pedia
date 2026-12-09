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
        $label = trim((string) ($_POST['label'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $priority = max(0, min(1, (float) ($_POST['priority'] ?? 0.5)));
        $status = (int) ($_POST['status'] ?? 1);
        $sort = (int) ($_POST['sort'] ?? 0);

        if ($label === '' || $url === '') {
            flash('success', 'Label dan URL wajib diisi.');
            redirect('/admin/sitemap.php');
        }

        if ($action === 'create') {
            $pdo->prepare('INSERT INTO sitemap_urls (label, url, priority, status, sort) VALUES (:l, :u, :p, :st, :sort)')
                ->execute([':l' => $label, ':u' => $url, ':p' => $priority, ':st' => $status, ':sort' => $sort]);
            logAdmin((int) $me['id'], 'create sitemap url ' . $url, 'sitemap_urls');
            flash('success', 'URL sitemap disimpan.');
        } else {
            $pdo->prepare('UPDATE sitemap_urls SET label = :l, url = :u, priority = :p, status = :st, sort = :sort WHERE id = :id')
                ->execute([':l' => $label, ':u' => $url, ':p' => $priority, ':st' => $status, ':sort' => $sort, ':id' => $id]);
            logAdmin((int) $me['id'], 'update sitemap url ' . $url, 'sitemap_urls', (string) $id);
            flash('success', 'URL sitemap diperbarui.');
        }
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM sitemap_urls WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete sitemap url #' . $id, 'sitemap_urls', (string) $id);
        flash('success', 'URL sitemap dihapus.');
    }

    redirect('/admin/sitemap.php');
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM sitemap_urls WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch();
}

$urls = $pdo->query('SELECT * FROM sitemap_urls ORDER BY sort ASC, id DESC LIMIT 200')->fetchAll();
$pageCount = (int) $pdo->query('SELECT COUNT(*) FROM pages WHERE status = 1')->fetchColumn();
$postCount = (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE status = 1")->fetchColumn();
$urlCount = (int) $pdo->query('SELECT COUNT(*) FROM sitemap_urls WHERE status = 1')->fetchColumn();

admin_header('Sitemap');
?>
<div class="admin-card p-5 mb-6">
    <div class="flex items-center gap-6 text-sm flex-wrap">
        <div><span class="text-slate-500">Halaman publik:</span> <b><?= $pageCount ?></b></div>
        <div><span class="text-slate-500">Blog/berita:</span> <b><?= $postCount ?></b></div>
        <div><span class="text-slate-500">URL custom aktif:</span> <b><?= $urlCount ?></b></div>
        <a href="/sitemap.php" target="_blank" class="text-sky-500 underline text-xs">Lihat sitemap XML</a>
    </div>
</div>

<div class="admin-card p-5 mb-6">
    <h2 class="font-semibold mb-3">URL Otomatis (dari Halaman & Blog)</h2>
    <p class="text-xs text-slate-500 mb-3">URL ini otomatis masuk sitemap jika publik. Tidak perlu ditambahkan manual.</p>
    <div class="space-y-1 text-sm">
        <div class="text-slate-600"><b><?= e(rtrim((string) setting('app_url', ''), '/')) ?>/</b> <span class="text-slate-400">(home)</span></div>
        <div class="text-slate-600"><b><?= e(rtrim((string) setting('app_url', ''), '/')) ?>/services</b> <span class="text-slate-400">(halaman layanan)</span></div>
        <div class="text-slate-600"><b><?= e(rtrim((string) setting('app_url', ''), '/')) ?>/blog</b> <span class="text-slate-400">(halaman blog)</span></div>
    </div>
    <?php
    $pages = $pdo->query("SELECT title, slug, updated_at FROM pages WHERE status = 1 ORDER BY sort ASC, id ASC")->fetchAll();
    $posts = $pdo->query("SELECT title, slug, updated_at FROM posts WHERE status = 1 ORDER BY updated_at DESC LIMIT 200")->fetchAll();
    if ($pages !== [] || $posts !== []): ?>
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php if ($pages !== []): ?>
        <div>
            <div class="text-xs font-semibold text-slate-500 mb-2">Halaman (<?= count($pages) ?>)</div>
            <div class="space-y-1 text-xs max-h-48 overflow-auto">
                <?php foreach ($pages as $p): ?>
                <div class="text-slate-600"><?= e($p['title']) ?> <span class="text-slate-400">/page.php?slug=<?= e($p['slug']) ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($posts !== []): ?>
        <div>
            <div class="text-xs font-semibold text-slate-500 mb-2">Blog/Berita (<?= count($posts) ?>)</div>
            <div class="space-y-1 text-xs max-h-48 overflow-auto">
                <?php foreach ($posts as $p): ?>
                <div class="text-slate-600"><?= e($p['title']) ?> <span class="text-slate-400">/blog.php?slug=<?= e($p['slug']) ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($editing !== false): ?>
<div class="admin-card p-6 mb-6">
    <h2 class="font-semibold mb-4"><?= $editing === null ? 'Tambah URL' : 'Edit URL #' . (int) $editing['id'] ?></h2>
    <form method="post" class="space-y-4">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="<?= $editing === null ? 'create' : 'update' ?>">
        <?php if ($editing !== null): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium mb-1">Label</label>
                <input type="text" name="label" value="<?= $editing ? e($editing['label']) : '' ?>" required class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Status</label>
                <select name="status" class="w-full admin-input">
                    <option value="1" <?= $editing && (int) $editing['status'] === 1 ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $editing && (int) $editing['status'] === 0 ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
        </div>
        <div><label class="block text-sm font-medium mb-1">URL (path lokal atau URL lengkap)</label>
            <input type="text" name="url" value="<?= $editing ? e($editing['url']) : '' ?>" placeholder="/kontak.php atau https://..." required class="w-full admin-input"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium mb-1">Priority (0.0 - 1.0)</label>
                <input type="number" name="priority" step="0.1" min="0" max="1" value="<?= $editing ? e($editing['priority']) : '0.5' ?>" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Urutan</label>
                <input type="number" name="sort" value="<?= $editing ? (int) $editing['sort'] : 0 ?>" class="w-full admin-input"></div>
        </div>
        <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        <a href="/admin/sitemap.php" class="text-sm text-slate-500">Batal</a>
    </form>
</div>
<?php endif; ?>

<?php if ($editing === null): ?>
<div class="mb-6"><a href="/admin/sitemap.php?edit=new" class="admin-btn-primary text-sm font-semibold" style="background:var(--primary)">+ Tambah URL</a></div>
<?php endif; ?>

<div class="admin-card overflow-hidden">
    <div class="table-scroll overflow-x-auto">
    <table class="w-full text-sm min-w-[680px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Label</th><th class="px-4 py-3">URL</th><th class="px-4 py-3">Priority</th><th class="px-4 py-3">Aktif</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($urls === []): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada URL custom.</td></tr><?php endif; ?>
            <?php foreach ($urls as $u): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $u['id'] ?></td>
                <td class="px-4 py-3 font-medium"><?= e($u['label']) ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($u['url']) ?></td>
                <td class="px-4 py-3"><?= e($u['priority']) ?></td>
                <td class="px-4 py-3"><?= (int) $u['status'] === 1 ? '<span class="text-green-600">Ya</span>' : 'Tidak' ?></td>
                <td class="px-4 py-3 space-x-2 text-xs">
                    <a href="/admin/sitemap.php?edit=<?= (int) $u['id'] ?>" class="text-primary underline">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirm('Hapus?')">
                        <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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