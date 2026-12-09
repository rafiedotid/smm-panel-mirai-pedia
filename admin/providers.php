<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $adapter = trim((string) ($_POST['adapter'] ?? 'mirai_pedia'));
        $url = trim((string) ($_POST['api_url'] ?? ''));
        $apiKey = trim((string) ($_POST['api_key'] ?? ''));
        $secret = trim((string) ($_POST['secret_key'] ?? ''));
        if ($name !== '' && $url !== '') {
            $pdo->prepare('INSERT INTO providers (name, adapter, api_url, api_key_encrypted, secret_key_encrypted, is_default, status) VALUES (:n, :a, :u, :ak, :sk, 0, 1)')
                ->execute([
                    ':n'  => $name,
                    ':a'  => $adapter,
                    ':u'  => $url,
                    ':ak' => $apiKey !== '' ? encryptValue($apiKey) : null,
                    ':sk' => $secret !== '' ? encryptValue($secret) : null,
                ]);
            logAdmin((int) $me['id'], 'create provider ' . $name, 'providers');
            flash('success', 'Provider dibuat.');
        }
    }

    if ($action === 'toggle') {
        $pdo->prepare('UPDATE providers SET status = IF(status = 1, 0, 1) WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'toggle provider #' . $id, 'providers', (string) $id);
        flash('success', 'Status provider diubah.');
    }

    if ($action === 'set_default') {
        $pdo->prepare('UPDATE providers SET is_default = 0')->execute();
        $pdo->prepare('UPDATE providers SET is_default = 1 WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'set default provider #' . $id, 'providers', (string) $id);
        flash('success', 'Provider default diubah.');
    }

    if ($action === 'edit') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $adapter = trim((string) ($_POST['adapter'] ?? 'mirai_pedia'));
        $url = trim((string) ($_POST['api_url'] ?? ''));
        $apiKey = trim((string) ($_POST['api_key'] ?? ''));
        $secret = trim((string) ($_POST['secret_key'] ?? ''));
        if ($name !== '' && $url !== '') {
            $sql = 'UPDATE providers SET name = :n, adapter = :a, api_url = :u';
            $params = [':n' => $name, ':a' => $adapter, ':u' => $url];
            if ($apiKey !== '') {
                $sql .= ', api_key_encrypted = :ak';
                $params[':ak'] = encryptValue($apiKey);
            }
            if ($secret !== '') {
                $sql .= ', secret_key_encrypted = :sk';
                $params[':sk'] = encryptValue($secret);
            }
            $sql .= ' WHERE id = :id';
            $params[':id'] = $id;
            $pdo->prepare($sql)->execute($params);
            logAdmin((int) $me['id'], 'edit provider #' . $id, 'providers', (string) $id);
            flash('success', 'Provider diperbarui.');
        }
    }

    if ($action === 'test') {
        require_once dirname(__DIR__) . '/includes/ProviderClient.php';
        require_once dirname(__DIR__) . '/includes/MiraiPediaProvider.php';
        try {
            $client = MiraiPediaProvider::resource();
            $profile = $client->profile();
            flash('success', 'Koneksi OK. Saldo provider: ' . e(money($profile['balance'] ?? 0)));
            logAdmin((int) $me['id'], 'test provider #' . $id, 'providers', (string) $id);
        } catch (Throwable $e) {
            flash('success', 'Koneksi gagal: ' . $e->getMessage());
        }
    }

    redirect('/admin/providers.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = ' WHERE name LIKE :s OR api_url LIKE :s2 OR adapter LIKE :s3';
    $params = [':s' => '%' . $search . '%', ':s2' => '%' . $search . '%', ':s3' => '%' . $search . '%'];
}
$stmt = $pdo->prepare('SELECT * FROM providers' . $where . ' ORDER BY is_default DESC, id ASC');
$stmt->execute($params);
$providers = $stmt->fetchAll();

admin_header('Providers');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari nama, URL, atau adapter..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/providers.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>
<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[900px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Adapter</th><th class="px-4 py-3">URL</th><th class="px-4 py-3">API Key</th><th class="px-4 py-3">Default</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($providers === []): ?><tr><td colspan="8" class="px-4 py-8 text-center text-slate-400"><?= $search !== '' ? 'Tidak ada provider yang cocok.' : 'Belum ada provider.' ?></td></tr><?php endif; ?>
            <?php foreach ($providers as $p):
                $rawAk = providerCredentials((int) $p['id'])['api_key'] ?? '';
                if ($rawAk !== '') {
                    $akLabel = e(substr($rawAk, 0, 6)) . '<span class="text-slate-400">&#9679;&#9679;&#9679;&#9679;</span>' . e(substr($rawAk, -4));
                } else {
                    $akLabel = '<span class="text-slate-400">dari config</span>';
                }
            ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $p['id'] ?></td>
                <td class="px-4 py-3 font-medium"><?= e($p['name']) ?></td>
                <td class="px-4 py-3"><?= e($p['adapter']) ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs break-all"><?= e($p['api_url']) ?></td>
                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= $akLabel ?></td>
                <td class="px-4 py-3"><?= (int) $p['is_default'] === 1 ? '<span class="admin-badge admin-badge-blue">DEFAULT</span>' : '-' ?></td>
                <td class="px-4 py-3"><?= (int) $p['status'] === 1 ? '<span class="admin-badge admin-badge-green">Aktif</span>' : '<span class="admin-badge admin-badge-red">Nonaktif</span>' ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button type="button" class="admin-btn-ghost text-xs" onclick="toggleEdit(<?= (int) $p['id'] ?>)">Edit</button>
                    <form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="test"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="admin-btn-ghost text-xs">Test</button></form>
                    <form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="admin-btn-ghost text-xs">Toggle</button></form>
                    <?php if ((int) $p['is_default'] !== 1): ?>
                        <form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="set_default"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="admin-btn-primary text-xs" style="background:var(--primary)">Jadikan default</button></form>
                    <?php endif; ?>
                </td>
            </tr>
            <tr id="edit-row-<?= (int) $p['id'] ?>" class="hidden bg-slate-50">
                <td colspan="8" class="px-4 py-4">
                    <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <div><label class="block text-xs font-medium mb-1">Nama</label><input type="text" name="name" value="<?= e($p['name']) ?>" required class="w-full admin-input"></div>
                        <div><label class="block text-xs font-medium mb-1">Adapter</label>
                            <select name="adapter" class="w-full admin-input">
                                <option value="mirai_pedia" <?= $p['adapter'] === 'mirai_pedia' ? 'selected' : '' ?>>mirai_pedia</option>
                            </select>
                        </div>
                        <div class="md:col-span-2"><label class="block text-xs font-medium mb-1">API URL</label><input type="text" name="api_url" value="<?= e($p['api_url']) ?>" required class="w-full admin-input"></div>
                        <div><label class="block text-xs font-medium mb-1">API Key</label><input type="text" name="api_key" placeholder="Kosongkan jika tidak diubah" class="w-full admin-input"></div>
                        <div><label class="block text-xs font-medium mb-1">Secret Key</label><input type="text" name="secret_key" placeholder="Kosongkan jika tidak diubah" class="w-full admin-input"></div>
                        <div class="md:col-span-2 flex gap-2">
                            <button class="admin-btn-primary text-sm font-semibold" style="background:var(--primary)">Simpan</button>
                            <button type="button" class="admin-btn-ghost text-sm" onclick="toggleEdit(<?= (int) $p['id'] ?>)">Batal</button>
                        </div>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="admin-card p-6 mt-6 max-w-lg">
    <h2 class="font-semibold mb-4">Tambah Provider Baru</h2>
    <form method="post" class="space-y-4">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <div><label class="block text-sm font-medium mb-1">Nama</label><input type="text" name="name" required class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Adapter</label>
            <select name="adapter" class="w-full admin-input">
                <option value="mirai_pedia">mirai_pedia</option>
            </select>
        </div>
        <div><label class="block text-sm font-medium mb-1">API URL</label><input type="text" name="api_url" required class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">API Key</label><input type="text" name="api_key" class="w-full admin-input"></div>
        <div><label class="block text-sm font-medium mb-1">Secret Key</label><input type="text" name="secret_key" class="w-full admin-input"></div>
        <p class="text-xs text-slate-500">API key &amp; secret disimpan terenkripsi di database. Jika dikosongkan, kredensial mengikuti config/config.php untuk adapter yang dipilih.</p>
        <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Tambah</button>
    </form>
</div>
<script>
function toggleEdit(id){
    const el = document.getElementById('edit-row-' + id);
    if (el) el.classList.toggle('hidden');
}
</script>
<?php
admin_footer();