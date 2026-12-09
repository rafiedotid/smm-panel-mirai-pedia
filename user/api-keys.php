<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$message = flashGet('success');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

if ($action === 'create') {
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM api_keys WHERE user_id = :uid AND status = \'active\'');
        $cnt->execute([':uid' => $user['id']]);
        if ((int) $cnt->fetchColumn() > 0) {
            $error = 'Anda hanya boleh memiliki 1 API key aktif. Gunakan tombol <b>Regenerate</b> untuk membuat key baru.';
        } else {
            $name = trim((string) ($_POST['name'] ?? 'API Key'));
            $key = bin2hex(random_bytes(32));
            $stmt = $pdo->prepare('INSERT INTO api_keys (user_id, name, api_key, status) VALUES (:uid, :name, :key, \'active\')');
            $stmt->execute([':uid' => $user['id'], ':name' => mb_substr($name, 0, 100), ':key' => $key]);
            logUser((int) $user['id'], 'api key created');
            flash('success', 'API key baru dibuat: ' . $key);
            redirect('/user/api-keys.php');
        }
    }

    if ($action === 'renew') {
        $key = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare('UPDATE api_keys SET api_key = :key, status = \'active\', updated_at = NOW() WHERE id = :id AND user_id = :uid');
        $stmt->execute([':key' => $key, ':id' => $id, ':uid' => $user['id']]);
        logUser((int) $user['id'], 'api key renewed #' . $id);
        $message = 'API key baru: ' . $key;
    }
}

$stmt = $pdo->prepare('SELECT * FROM api_keys WHERE user_id = :uid ORDER BY id DESC');
$stmt->execute([':uid' => $user['id']]);
$keys = $stmt->fetchAll();
$hasActive = false;
foreach ($keys as $k) {
    if ($k['status'] === 'active') {
        $hasActive = true;
        break;
    }
}

user_header('API Keys');
?>
<h1 class="text-2xl font-bold mb-6">API Keys</h1>

<?php if ($message): ?><div class="mb-4 p-3 rounded-lg bg-green-100 text-green-800 text-sm break-all"><?= e(is_array($message) ? implode(' ', $message) : $message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm"><?= e($error) ?></div><?php endif; ?>

<?php if (!$hasActive): ?>
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 mb-6 max-w-lg">
    <h2 class="font-semibold mb-4">Buat API Key Baru</h2>
    <p class="text-xs text-gray-500 mb-4">Setiap akun hanya boleh memiliki <b>1 API key aktif</b>. Key terhubung ke saldo akun Anda dan dapat dipakai untuk order via URL <code class="bg-gray-100 px-1">/api/order</code>.</p>
    <form method="post" class="flex gap-2">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <input type="text" name="name" value="Website" class="flex-1 px-3 py-2 border rounded-lg text-sm">
        <button type="submit" class="px-4 py-2 rounded-lg text-white text-sm font-semibold" style="background:var(--primary)">Buat</button>
    </form>
</div>
<?php else: ?>
<div class="mb-6 p-4 rounded-lg bg-blue-50 text-blue-800 text-sm">Anda sudah memiliki API key aktif. Gunakan tombol <b>Regenerate</b> untuk membuat key baru (yang lama langsung tidak berlaku lagi).</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
    <div class="table-scroll">
    <table class="w-full text-sm min-w-[640px]">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3">Nama</th>
                <th class="px-4 py-3">Key</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Terakhir Dipakai</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php if ($keys === []): ?>
                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada API key.</td></tr>
            <?php endif; ?>
            <?php foreach ($keys as $k): ?>
            <tr>
                <td class="px-4 py-3"><?= e($k['name']) ?></td>
                <td class="px-4 py-3 font-mono text-xs text-gray-500"><?= e(substr($k['api_key'], 0, 16)) ?>...</td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs <?= $k['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' ?>"><?= e($k['status']) ?></span></td>
                <td class="px-4 py-3 text-gray-500"><?= e($k['last_used_at'] ?? '-') ?></td>
<td class="px-4 py-3 text-right space-x-2">
                    <?php if ($k['status'] === 'active'): ?>
                    <button type="button" class="text-xs text-gray-500 underline" onclick="copyKey(this)" data-key="<?= e($k['api_key']) ?>">Salin</button>
                    <?php endif; ?>
<form method="post" class="inline">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="renew">
                        <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                        <button class="text-xs text-primary underline">Regenerate</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<script>
function copyKey(btn){
    navigator.clipboard.writeText(btn.dataset.key).then(() => {
        const old = btn.textContent;
        btn.textContent = 'Tersalin';
        setTimeout(() => btn.textContent = old, 1500);
    }).catch(() => alert('Gagal menyalin key.'));
}
</script>
<?php
user_footer();
