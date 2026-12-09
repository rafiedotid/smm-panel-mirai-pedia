<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();

$refills = $pdo->query(
    'SELECT r.*, o.user_id, u.name, u.username, o.target, o.service_id
       FROM refills r JOIN orders o ON o.id = r.order_id JOIN users u ON u.id = o.user_id
      ORDER BY r.id DESC LIMIT 200'
)->fetchAll();

admin_header('Refill');
?>
<div class="admin-card overflow-hidden overflow-x-auto table-scroll">
    <table class="w-full text-sm min-w-[800px]">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Order</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Provider Refill</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Tanggal</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($refills === []): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada refill.</td></tr><?php endif; ?>
            <?php foreach ($refills as $r): ?>
            <tr>
                <td class="px-4 py-3">#<?= (int) $r['id'] ?></td>
                <td class="px-4 py-3">#<?= (int) $r['order_id'] ?></td>
                <td class="px-4 py-3">
                    <?= e(userDisplayName($r)) ?>
                    <div class="text-[10px] text-slate-400">@<?= e($r['username']) ?></div>
                </td>
                <td class="px-4 py-3 text-slate-500 text-xs"><?= e($r['provider_refill_id'] ?? '-') ?></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md text-xs font-medium bg-slate-100"><?= e($r['status']) ?></span></td>
                <td class="px-4 py-3 text-slate-500"><?= e($r['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
admin_footer();