<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

$filterUserId = (int) ($_GET['user'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));

$sql = 'SELECT k.*, u.name, u.username FROM api_keys k JOIN users u ON u.id = k.user_id';
$params = [];
$conds = [];
if ($filterUserId > 0) { $conds[] = 'k.user_id = :uid'; $params[':uid'] = $filterUserId; }
if ($search !== '') {
    $conds[] = '(k.name LIKE :s OR k.api_key LIKE :s2 OR u.name LIKE :s3 OR u.username LIKE :s4)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
    $params[':s3'] = '%' . $search . '%';
    $params[':s4'] = '%' . $search . '%';
}
if ($conds !== []) { $sql .= ' WHERE ' . implode(' AND ', $conds); }
$sql .= ' ORDER BY k.id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$keys = $stmt->fetchAll();

admin_header('API Keys');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <?php if ($filterUserId > 0): ?>
        <span class="px-3 py-2 rounded-lg bg-blue-50 text-blue-700 text-xs font-medium flex items-center gap-2">
            Filter user #<?= $filterUserId ?>
            <a href="/admin/api-keys.php" class="underline">&times;</a>
        </span>
    <?php endif; ?>
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari nama, username, atau key..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/api-keys.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[900px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Key</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Last Used</th><th class="px-4 py-3">Dibuat</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($keys === []): ?><tr><td colspan="7" class="px-4 py-8 text-center text-slate-400"><?= $search !== '' ? 'Tidak ada API key yang cocok.' : 'Belum ada API key.' ?></td></tr><?php endif; ?>
            <?php foreach ($keys as $k): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $k['id'] ?></td>
                <td class="px-4 py-3">
                    <a href="/admin/api-keys.php?user=<?= (int) $k['user_id'] ?>" class="hover:underline"><?= e(userDisplayName($k)) ?></a>
                    <div class="text-[10px] text-slate-400">@<?= e($k['username']) ?></div>
                </td>
                <td class="px-4 py-3"><?= e($k['name'] ?? '-') ?></td>
                <td class="px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs text-slate-500 break-all"><?= e($k['api_key']) ?></span>
                        <button type="button" data-key="<?= e($k['api_key']) ?>" onclick="copyKey(this)" class="admin-btn-ghost text-xs px-2 py-1 min-h-0 shrink-0">Salin</button>
                    </div>
                </td>
                <td class="px-4 py-3"><?= $k['status'] === 'active' ? '<span class="admin-badge admin-badge-green">Aktif</span>' : '<span class="admin-badge admin-badge-slate">' . e($k['status']) . '</span>' ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($k['last_used_at'] ?? '-') ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($k['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<script>
function copyKey(btn){
    const text = btn.getAttribute('data-key');
    const done = function(){ btn.textContent = 'Tersalin'; setTimeout(function(){ btn.textContent = 'Salin'; }, 1500); };
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(done).catch(function(){
            const ta = document.createElement('textarea');
            ta.value = text; document.body.appendChild(ta); ta.select();
            document.execCommand('copy'); document.body.removeChild(ta); done();
        });
    } else {
        const ta = document.createElement('textarea');
        ta.value = text; document.body.appendChild(ta); ta.select();
        document.execCommand('copy'); document.body.removeChild(ta); done();
    }
}
</script>
<?php
admin_footer();