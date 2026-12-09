<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$type = (string) ($_GET['type'] ?? 'user');

if ($type === 'admin') {
    $rows = $pdo->query('SELECT l.*, u.name, u.username FROM admin_logs l JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT 300')->fetchAll();
} else {
    $rows = $pdo->query('SELECT l.*, u.name, u.username FROM user_logs l JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 300')->fetchAll();
}

admin_header('Log');
?>
<div class="filter-card flex flex-wrap gap-2 items-center">
    <a href="/admin/logs.php?type=user" class="px-3 py-1.5 rounded-lg text-sm <?= $type === 'user' ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' ?>">Log Pengguna</a>
    <a href="/admin/logs.php?type=admin" class="px-3 py-1.5 rounded-lg text-sm <?= $type === 'admin' ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' ?>">Log Admin</a>
    <a href="/admin/logs.php?type=sync" class="px-3 py-1.5 rounded-lg text-sm <?= $type === 'sync' ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' ?>">Provider Sync</a>
</div>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">IP</th><th class="px-4 py-3">Tanggal</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($type === 'sync'): ?>
                <?php $syncs = $pdo->query('SELECT l.*, p.name AS provider_name FROM provider_sync_logs l LEFT JOIN providers p ON p.id = l.provider_id ORDER BY l.id DESC LIMIT 300')->fetchAll(); ?>
                <?php if ($syncs === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada log.</td></tr><?php endif; ?>
                <?php foreach ($syncs as $l): ?>
                <tr>
                    <td class="px-4 py-3">#<?= (int) $l['id'] ?></td>
                    <td class="px-4 py-3"><?= e($l['provider_name'] ?? $l['provider_id']) ?></td>
                    <td class="px-4 py-3"><?= e($l['action']) ?> <span class="text-xs text-slate-400">[<?= e($l['status']) ?>]</span></td>
                    <td class="px-4 py-3 text-slate-400 text-xs max-w-[300px] truncate"><?= e($l['message']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($l['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <?php if ($rows === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada log.</td></tr><?php endif; ?>
                <?php foreach ($rows as $l): ?>
                <tr>
                    <td class="px-4 py-3">#<?= (int) $l['id'] ?></td>
                    <td class="px-4 py-3">
                        <?= e(userDisplayName($l)) ?>
                        <div class="text-[10px] text-slate-400">@<?= e($l['username']) ?></div>
                    </td>
                    <td class="px-4 py-3"><?= e($l['action']) ?></td>
                    <td class="px-4 py-3 text-slate-400"><?= e($l['ip_address'] ?? '-') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($l['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<?php
admin_footer();