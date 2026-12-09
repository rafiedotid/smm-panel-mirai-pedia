<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require dirname(__DIR__) . '/includes/OrderService.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'refresh') {
        (new OrderService())->refreshOrder($id);
        logAdmin((int) $me['id'], 'refresh order #' . $id, 'orders', (string) $id);
        flash('success', 'Status order diperbarui.');
    }

    if ($action === 'refund') {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $order = $stmt->fetch();
        if ($order === false) {
            flash('success', 'Order tidak ditemukan.');
        } else {
            $start = max(0, (int) ($_POST['start_count'] ?? (int) $order['start_count']));
            $remains = max(0, (int) ($_POST['remains'] ?? (int) $order['remains']));
            $quantity = max(1, (int) $order['quantity']);
            $remains = min($remains, $quantity);
            $price = (float) $order['price'];
            $full = $remains >= $quantity;
            $refundAmount = $full ? $price : round($price * $remains / $quantity, 2);
            $refundAmount = min($refundAmount, $price);

            if ($refundAmount <= 0) {
                flash('success', 'Refund dibatalkan: sisa 0, tidak ada yang direfund.');
            } else {
                try {
                    $pdo->prepare('UPDATE orders SET start_count = :sc, remains = :rem WHERE id = :id')
                        ->execute([':sc' => $start, ':rem' => $remains, ':id' => $id]);
                    (new AccountingService())->refundOrder($id, (int) $order['user_id'], $refundAmount, $full ? 'canceled' : 'partial');
                    logAdmin((int) $me['id'], 'refund order #' . $id . ' ' . ($full ? 'full' : 'partial') . ' ' . $refundAmount, 'orders', (string) $id);
                    flash('success', "Refund order #$id " . ($full ? 'FULL' : 'SEBAGIAN') . ' sebesar ' . money($refundAmount) . ' ke user (sisa ' . $remains . ' dari ' . $quantity . ').');
                } catch (Throwable $e) {
                    flash('success', 'Refund gagal: ' . $e->getMessage());
                }
            }
        }
    }

    if ($action === 'set_status') {
        $status = (string) ($_POST['status'] ?? '');
        if (in_array($status, ['pending', 'processing', 'in_progress', 'partial', 'completed', 'canceled'], true)) {
            $pdo->prepare('UPDATE orders SET status = :s, updated_at = NOW() WHERE id = :id')
                ->execute([':s' => $status, ':id' => $id]);
            logAdmin((int) $me['id'], "set order status $status #$id", 'orders', (string) $id);
            flash('success', 'Status diubah.');
        }
    }

    if ($action === 'bulk_status') {
        $status = (string) ($_POST['status'] ?? '');
        $idsRaw = (string) ($_POST['ids'] ?? '');
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)), fn(int $v) => $v > 0);
        if (in_array($status, ['pending', 'processing', 'in_progress', 'partial', 'completed', 'canceled'], true) && $ids !== []) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id IN ($in)")
                ->execute(array_merge([$status], $ids));
            logAdmin((int) $me['id'], "bulk set order status $status (" . count($ids) . ' order)', 'orders');
            flash('success', count($ids) . ' order diubah status menjadi ' . $status . '.');
        } else {
            flash('success', 'Tidak ada order valid untuk diubah.');
        }
    }

    redirect('/admin/orders.php');
}

$statusesSel = (array) ($_GET['status'] ?? []);
$userId = (int) ($_GET['user'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));
$start = (string) ($_GET['start'] ?? '');
$end = (string) ($_GET['end'] ?? '');
$sourceFilter = (string) ($_GET['source'] ?? '');

$where = ' WHERE 1 = 1';
$params = [];
$where .= statusClause($statusesSel, 'st', 'o.status', $params);
if ($userId > 0) { $where .= ' AND o.user_id = :uid'; $params[':uid'] = $userId; }
if ($search !== '') {
    $where .= multiSearch($search, [['u.username', 'like'], ['o.target', 'like'], ['o.provider_ref_id', 'like'], ['o.id', 'eq']], 'q', $params);
}
if ($start !== '') { $where .= ' AND o.created_at >= :start'; $params[':start'] = $start . ' 00:00:00'; }
if ($end !== '') { $where .= ' AND o.created_at <= :end'; $params[':end'] = $end . ' 23:59:59'; }
if ($sourceFilter !== '') { $where .= ' AND o.source = :src'; $params[':src'] = $sourceFilter; }

$from = 'FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN services s ON s.id = o.service_id';

$stmt = $pdo->prepare('SELECT COUNT(*) ' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(o.price), 0) AS revenue, COALESCE(SUM(o.provider_cost), 0) AS cost ' . $from . $where);
$stmt->execute($params);
$sum = $stmt->fetch();

$pg = paginate($total, 25);
$stmt = $pdo->prepare('SELECT o.*, u.name, u.username, s.name AS service_name ' . $from . $where . ' ORDER BY o.id DESC LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $pg['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();

function adminOrderBadge(string $st): string
{
    $map = [
        'pending'     => 'bg-amber-100 text-amber-800 border-amber-200',
        'processing'  => 'bg-blue-100 text-blue-800 border-blue-200',
        'in_progress' => 'bg-cyan-100 text-cyan-800 border-cyan-200',
        'partial'     => 'bg-indigo-100 text-indigo-800 border-indigo-200',
        'completed'   => 'bg-green-100 text-green-800 border-green-200',
        'canceled'    => 'bg-slate-100 text-slate-700 border-slate-200',
    ];
    $c = $map[$st] ?? 'bg-gray-100 text-gray-700 border-gray-200';
    $label = ucfirst(str_replace('_', ' ', $st));
    return '<span class="px-2.5 py-1 rounded-full text-[11px] font-bold tracking-wide border whitespace-nowrap ' . $c . '">' . e($label) . '</span>';
}

$statuses = ['pending', 'processing', 'in_progress', 'partial', 'completed', 'canceled'];

admin_header('Pesanan');
?>

<!-- Section Statistik -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 transition-all hover:shadow-md">
        <div class="flex items-center justify-between">
            <div class="text-sm font-medium text-slate-500">Total Pesanan</div>
            <div class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center text-slate-500">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path></svg>
            </div>
        </div>
        <div class="text-2xl font-black mt-2 text-slate-800"><?= number_format((int) $sum['n']) ?></div>
    </div>
    
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 transition-all hover:shadow-md">
        <div class="flex items-center justify-between">
            <div class="text-sm font-medium text-slate-500">Revenue Jual</div>
            <div class="w-8 h-8 rounded-full bg-green-50 flex items-center justify-center text-green-500">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </div>
        </div>
        <div class="text-2xl font-black mt-2 text-green-600"><?= e(money($sum['revenue'])) ?></div>
    </div>
    
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 transition-all hover:shadow-md">
        <div class="flex items-center justify-between">
            <div class="text-sm font-medium text-slate-500">Cost Provider</div>
            <div class="w-8 h-8 rounded-full bg-amber-50 flex items-center justify-center text-amber-500">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path></svg>
            </div>
        </div>
        <div class="text-2xl font-black mt-2 text-amber-500"><?= e(money($sum['cost'])) ?></div>
    </div>
    
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 transition-all hover:shadow-md">
        <div class="flex items-center justify-between">
            <div class="text-sm font-medium text-slate-500">Laba Kotor</div>
            <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            </div>
        </div>
        <div class="text-2xl font-black mt-2" style="color:var(--primary)"><?= e(money((float) $sum['revenue'] - (float) $sum['cost'])) ?></div>
    </div>
</div>

<!-- Section Filter -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4 mb-6">
    <form class="flex flex-col gap-4 text-sm">
        
        <!-- Baris Atas: Search Bar -->
        <div class="w-full">
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
                <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari target, username, ID... (koma untuk multi)" class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-all">
            </div>
        </div>
        
        <!-- Baris Bawah: Filter Lainnya -->
        <div class="flex flex-wrap items-center gap-4">
            
            <div class="flex flex-wrap gap-2 items-center text-xs">
                <?php foreach ($statuses as $st): ?>
                    <label class="cursor-pointer">
                        <input type="checkbox" name="status[]" value="<?= $st ?>" <?= in_array($st, $statusesSel, true) ? 'checked' : '' ?> class="peer hidden">
                        <div class="px-3 py-1.5 rounded-full border border-slate-200 bg-slate-50 text-slate-600 font-medium transition-all peer-checked:bg-primary peer-checked:text-white peer-checked:border-primary hover:bg-slate-100">
                            <?= ucfirst(str_replace('_', ' ', $st)) ?>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="flex items-center gap-2">
                <input type="date" name="start" value="<?= e($start) ?>" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-600 focus:outline-none focus:border-primary transition-all">
                <span class="text-slate-400">-</span>
                <input type="date" name="end" value="<?= e($end) ?>" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-600 focus:outline-none focus:border-primary transition-all">
            </div>

            <select name="source" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-primary transition-all">
                <option value="">Semua Source</option>
                <option value="web" <?= $sourceFilter === 'web' ? 'selected' : '' ?>>Web</option>
                <option value="api" <?= $sourceFilter === 'api' ? 'selected' : '' ?>>API</option>
            </select>

            <!-- Tombol digeser ke kanan otomatis (ml-auto) -->
            <div class="flex gap-2 ml-auto">
                <button class="px-4 py-2 text-white rounded-lg font-medium shadow-sm transition-opacity hover:opacity-90" style="background:var(--primary)">Filter</button>
                <a href="/admin/orders.php" class="px-4 py-2 rounded-lg border border-slate-200 bg-white text-slate-600 font-medium hover:bg-slate-50 transition-colors">Reset</a>
            </div>
            
        </div>
    </form>
</div>

<form id="bulkStatusForm" method="post" class="hidden">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="bulk_status">
    <input type="hidden" name="ids" value="">
    <input type="hidden" name="status" value="">
</form>

<!-- Section Tabel -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[1100px]" data-multiselect="1" data-ms-status-form="bulkStatusForm">
            <thead class="bg-slate-50/80 border-b border-slate-200 text-left text-slate-500 text-xs uppercase tracking-wider font-semibold">
                <tr>
                    <th class="px-4 py-4 whitespace-nowrap">ID</th>
                    <th class="px-4 py-4">User</th>
                    <th class="px-4 py-4">Layanan</th>
                    <th class="px-4 py-4">Target</th>
                    <th class="px-4 py-4 whitespace-nowrap">Jml / Harga</th>
                    <th class="px-4 py-4">Status</th>
                    <th class="px-4 py-4">Ref Provider</th>
                    <th class="px-4 py-4 whitespace-nowrap">Waktu</th>
                    <th class="px-4 py-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($orders === []): ?>
                <tr>
                    <td colspan="9" class="px-4 py-12 text-center text-slate-400">
                        <div class="flex flex-col items-center justify-center">
                            <svg class="w-12 h-12 mb-3 text-slate-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
                            <span class="text-sm">Tidak ada pesanan yang ditemukan.</span>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>

                <?php foreach ($orders as $o): ?>
                <tr class="hover:bg-slate-50/50 transition-colors group">
                    <td class="px-4 py-3 align-top">
                        <div class="font-bold text-slate-700" data-copy-key="id">#<?= (int) $o['id'] ?></div>
                    </td>
                    <td class="px-4 py-3 align-top" data-copy-key="username">
                        <a href="/admin/users.php?search=<?= e($o['username']) ?>" class="font-semibold text-primary hover:underline"><?= e(userDisplayName($o)) ?></a>
                        <div class="text-[11px] text-slate-400 mt-0.5">@<?= e($o['username']) ?></div>
                    </td>
                    <td class="px-4 py-3 max-w-[220px] align-top" data-copy-key="service">
                        <div class="text-slate-700 font-medium truncate" title="<?= e($o['service_name'] ?? '') ?>"><?= e($o['service_name'] ?? '-') ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5 flex gap-2">
                            <span>Svc: <b class="text-slate-500">#<?= (int) $o['service_id'] ?></b></span>
                            <span>Prv: <b class="text-slate-500">#<?= e($o['provider_service_id'] ?? '-') ?></b></span>
                        </div>
                    </td>
                    <td class="px-4 py-3 align-top max-w-[200px]" data-copy-key="target">
                        <div class="text-slate-700 font-medium truncate" title="<?= e($o['target']) ?>"><?= e($o['target']) ?></div>
                    </td>
                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        <div class="font-bold text-slate-800"><?= (int) $o['quantity'] ?> pcs</div>
                        <div class="text-[11px] font-medium text-slate-500 mt-0.5"><?= e(money($o['price'])) ?></div>
                        <div class="text-[10px] text-slate-400">Laba: <?= e(money((float) $o['price'] - (float) $o['provider_cost'])) ?></div>
                    </td>
                    <td class="px-4 py-3 align-top">
                        <div class="flex items-center gap-1.5 mb-1">
                            <?= adminOrderBadge((string) $o['status']) ?>
                        </div>
                        <?php if (($o['source'] ?? 'web') === 'api'): ?>
                            <span class="inline-block px-1.5 py-0.5 rounded text-[10px] bg-purple-100 text-purple-700 font-medium border border-purple-200">API Order</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 align-top font-mono text-xs text-slate-500" data-copy-key="ref">
                        <?= e($o['provider_ref_id'] ?? '-') ?>
                    </td>
                    <td class="px-4 py-3 align-top text-slate-500 text-xs whitespace-nowrap">
                        <?= date('d M Y', strtotime($o['created_at'])) ?><br>
                        <span class="text-slate-400"><?= date('H:i:s', strtotime($o['created_at'])) ?></span>
                    </td>
                    <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-2">
                            <form method="post" class="inline m-0 p-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="refresh">
                                <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                <button type="submit" class="p-1.5 text-blue-600 bg-blue-50 hover:bg-blue-100 rounded-md transition-colors" title="Refresh API">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                </button>
                            </form>
                            <button type="button" class="p-1.5 text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors toggle-detail" data-target="od-<?= (int) $o['id'] ?>" title="Detail & Aksi">
                                <svg class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            </button>
                        </div>
                    </td>
                </tr>

                <!-- Accordion Detail Row -->
                <tr id="od-<?= (int) $o['id'] ?>" class="hidden bg-slate-50 border-b border-slate-200 shadow-inner" data-qty="<?= (int) $o['quantity'] ?>" data-price="<?= e($o['price']) ?>">
                    <td colspan="9" class="px-4 py-5">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                            
                            <!-- Info Kolom 1 -->
                            <div class="space-y-3">
                                <div>
                                    <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Target Asli</div>
                                    <div class="text-sm text-slate-700 break-all bg-white p-2 border border-slate-200 rounded-md font-mono"><?= e($o['target']) ?></div>
                                </div>
                                <?php if (!empty($o['comments'])): ?>
                                <div>
                                    <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Komentar / Data Ekstra</div>
                                    <div class="bg-white border border-slate-200 rounded-md p-2 text-xs whitespace-pre-wrap font-mono h-24 overflow-y-auto text-slate-600"><?= e($o['comments']) ?></div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Info Kolom 2 -->
                            <div class="space-y-3">
                                <div>
                                    <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Progress Tracker</div>
                                    <div class="bg-white p-3 rounded-md border border-slate-200 text-sm">
                                        <div class="flex justify-between border-b border-slate-100 pb-1 mb-1">
                                            <span class="text-slate-500">Start Count</span><span class="font-bold text-slate-700"><?= (int) $o['start_count'] ?></span>
                                        </div>
                                        <div class="flex justify-between border-b border-slate-100 pb-1 mb-1">
                                            <span class="text-slate-500">Remains (Sisa)</span><span class="font-bold text-amber-600"><?= (int) $o['remains'] ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-slate-500">Total Qty</span><span class="font-bold text-slate-700"><?= (int) $o['quantity'] ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Data Provider</div>
                                    <div class="text-xs text-slate-600 bg-white p-2 rounded-md border border-slate-200 space-y-1">
                                        <div>Provider ID: <b>#<?= (int) $o['provider_id'] ?></b></div>
                                        <div>Service ID: <b><?= e($o['provider_service_id'] ?? '-') ?></b></div>
                                        <div>Ref ID: <b class="font-mono text-primary"><?= e($o['provider_ref_id'] ?? '-') ?></b></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Action Forms (Span 2 cols on Desktop) -->
                            <div class="lg:col-span-2 space-y-4 bg-white p-4 rounded-lg border border-slate-200">
                                
                                <!-- Update Status Manual -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Ubah Status Manual</label>
                                    <form method="post" class="flex gap-2">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="set_status">
                                        <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                        <select name="status" class="flex-1 px-3 py-1.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary bg-slate-50">
                                            <?php foreach ($statuses as $st): ?>
                                                <option value="<?= $st ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $st)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="px-4 py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-sm font-medium transition-colors">Simpan</button>
                                    </form>
                                </div>

                                <hr class="border-slate-100">

                                <!-- Refund Section -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Tindakan Refund</label>
                                    <?php if ((int) ($o['is_refunded'] ?? 0) === 1): ?>
                                        <div class="bg-red-50 text-red-600 p-2.5 rounded-lg text-sm border border-red-100 flex items-center gap-2">
                                            <svg class="w-4 h-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path></svg>
                                            Pesanan ini sudah pernah direfund.
                                        </div>
                                    <?php else: ?>
                                        <form method="post" class="space-y-3" onsubmit="return confirm('Yakin ingin memproses refund order #<?= (int) $o['id'] ?>?')">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="refund">
                                            <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                            
                                            <div class="flex flex-wrap items-center gap-3">
                                                <div>
                                                    <span class="block text-[10px] text-slate-400 mb-0.5">Start Count</span>
                                                    <input type="number" name="start_count" min="0" value="<?= (int) $o['start_count'] ?>" oninput="refundHint(<?= (int) $o['id'] ?>)" class="w-24 px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500 transition-all">
                                                </div>
                                                <div>
                                                    <span class="block text-[10px] text-slate-400 mb-0.5">Sisa (Remains)</span>
                                                    <input type="number" name="remains" min="0" value="<?= (int) $o['remains'] ?>" oninput="refundHint(<?= (int) $o['id'] ?>)" class="w-24 px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500 transition-all">
                                                </div>
                                                <div class="flex-1 mt-4 lg:mt-3 text-right">
                                                    <div id="refhint-<?= (int) $o['id'] ?>" class="text-[12px] font-bold text-red-600 mb-1"></div>
                                                    <button class="w-full sm:w-auto px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors shadow-sm flex items-center justify-center gap-2">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                        Eksekusi Refund
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>

                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">
    <?php renderPagination($pg, '/admin/orders.php'); ?>
</div>

<script>
// Logic untuk kalkulasi hint nominal refund secara live
function refundHint(id){
    var tr = document.getElementById('od-' + id);
    if (!tr) return;
    var re = tr.querySelector('input[name="remains"]');
    var hint = document.getElementById('refhint-' + id);
    if (!re || !hint) return;
    var qty = parseInt(tr.dataset.qty, 10) || 1;
    var price = parseFloat(tr.dataset.price) || 0;
    var s = Math.max(0, parseInt(re.value, 10) || 0);
    if (s > qty) s = qty;
    var full = s >= qty;
    var amt = full ? price : Math.round(price * s / qty * 100) / 100;
    
    if (amt <= 0) {
        hint.textContent = 'Tidak ada dana dikembalikan (Sisa 0)';
        hint.style.color = '#94a3b8'; // slate-400
    } else {
        hint.textContent = (full ? 'Refund FULL: ' : 'Refund SEBAGIAN: ') + new Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', maximumFractionDigits:0}).format(amt);
        hint.style.color = full ? '#dc2626' : '#ea580c'; // red-600 atau orange-600
    }
}

// Logic untuk Toggle Detail Row "Sat Set"
document.addEventListener('DOMContentLoaded', function() {
    const toggleButtons = document.querySelectorAll('.toggle-detail');
    toggleButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const targetId = this.getAttribute('data-target');
            const targetRow = document.getElementById(targetId);
            const icon = this.querySelector('svg');
            
            if (targetRow.classList.contains('hidden')) {
                // Sembunyikan row lain dulu biar rapi
                document.querySelectorAll('tr[id^="od-"]').forEach(row => row.classList.add('hidden'));
                document.querySelectorAll('.toggle-detail svg').forEach(svg => svg.style.transform = 'rotate(0deg)');
                
                // Tampilkan yang diklik
                targetRow.classList.remove('hidden');
                icon.style.transform = 'rotate(180deg)';
                
                // Hitung otomatis refund hint saat dibuka
                const orderId = targetId.replace('od-', '');
                refundHint(orderId);
            } else {
                targetRow.classList.add('hidden');
                icon.style.transform = 'rotate(0deg)';
            }
        });
    });
});

// =========================================================================
// PATCH: Memastikan tombol "Ubah Status" di Floating Bar Multi-Select bekerja
// =========================================================================
document.addEventListener('click', function(e) {
    const el = e.target.closest('button, a, div');
    if (!el) return;
    
    const text = el.textContent.trim().toLowerCase();
    // Jika tombol yang diklik berisi teks "ubah status"
    if (text === 'ubah status') {
        e.preventDefault();
        e.stopPropagation();
        
        const form = document.getElementById('bulkStatusForm');
        if (!form) return;

        // 1. Cari dropdown status yang ada persis di sebelah tombol ini
        const container = el.parentElement;
        const selectEl = container.querySelector('select');
        const selectedStatus = selectEl ? selectEl.value : '';

        // 2. Scan tabel dan kumpulkan ID dari row yang tercentang checkbox-nya
        let ids = [];
        document.querySelectorAll('table[data-multiselect="1"] tbody tr').forEach(tr => {
            const cb = tr.querySelector('input[type="checkbox"]');
            if (cb && cb.checked) {
                // Tarik angka ID dari kolom target (contoh teks: #1234)
                const idEl = tr.querySelector('[data-copy-key="id"]');
                if (idEl) {
                    const rawId = idEl.textContent.replace(/\D/g, ''); // Buang simbol '#'
                    if (rawId) ids.push(rawId);
                }
            }
        });

        // 3. Masukkan data ke Hidden Form bawaan kamu
        const idInput = form.querySelector('input[name="ids"]');
        const statusInput = form.querySelector('input[name="status"]');

        if (ids.length > 0) idInput.value = ids.join(',');
        if (selectedStatus) statusInput.value = selectedStatus;

        // 4. Validasi kecil sebelum dilempar ke PHP
        if (!idInput.value || idInput.value === '') {
            alert('Pilih minimal 1 pesanan terlebih dahulu!');
            return;
        }

        if (!statusInput.value || statusInput.value === '' || statusInput.value === 'Status') {
            alert('Pilih status yang ingin diterapkan dari dropdown!');
            return;
        }

        // 5. Eksekusi submit!
        form.submit();
    }
});
</script>
<?php
admin_footer();