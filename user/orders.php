<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/OrderService.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$action = (string) ($_GET['action'] ?? 'list');
$message = flashGet('success');
$error = null;

// Helper Status Color
function getStatusTheme(string $status): array {
    $themes = [
        'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
        'processing' => 'bg-blue-50 text-blue-700 border-blue-200',
        'in_progress' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'partial' => 'bg-purple-50 text-purple-700 border-purple-200',
        'completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'canceled' => 'bg-rose-50 text-rose-700 border-rose-200',
    ];
    return ['class' => $themes[strtolower($status)] ?? 'bg-gray-50 text-gray-700 border-gray-200'];
}

// Aksi refill
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    try {
        $refill = (new OrderService())->createRefill((int) $user['id'], $orderId);
        $message = 'Refill diajukan untuk order #' . $orderId;
        logUser((int) $user['id'], 'refill order #' . $orderId);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// ==========================================
// HALAMAN DETAIL ORDER
// ==========================================
if ($action === 'detail' && isset($_GET['id'])) {
    $orderId = (int) $_GET['id'];
    $stmt = $pdo->prepare('SELECT o.*, s.name AS service_name, s.refill AS service_refill FROM orders o JOIN services s ON s.id = o.service_id WHERE o.id = :id AND o.user_id = :uid');
    $stmt->execute([':id' => $orderId, ':uid' => $user['id']]);
    $order = $stmt->fetch();

    if ($order === false) {
        redirect('/user/orders.php');
    }

    if (isset($_GET['refresh'])) {
        (new OrderService())->refreshOrder($orderId);
        redirect('/user/orders.php?action=detail&id=' . $orderId);
    }
    
    $theme = getStatusTheme((string) $order['status']);

    user_header('Detail Order #' . $orderId);
    ?>
    
    <div class="max-w-3xl mx-auto mb-10">
        <!-- Navigasi Kembali -->
        <a href="/user/orders.php" class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-gray-900 transition-colors group mb-6">
            <svg class="w-4 h-4 transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            Kembali ke Riwayat
        </a>

        <!-- Header Title -->
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Order #<?= (int) $order['id'] ?></h1>
            <span class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider border <?= $theme['class'] ?>">
                <?= e($order['status']) ?>
            </span>
        </div>

        <?php if ($message): ?>
            <div class="mb-6 p-4 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 text-sm font-medium flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <?= e($message) ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium flex items-start gap-3">
                <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- Card Detail -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="p-6 md:p-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                
                <!-- Info Layanan -->
                <div class="space-y-5">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100 pb-2">Informasi Layanan</h2>
                    
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Layanan</div>
                        <div class="text-sm font-bold text-gray-900 leading-snug">
                            <span class="text-gray-400 mr-1">#<?= (int) $order['service_id'] ?></span> 
                            <?= e($order['service_name']) ?>
                        </div>
                    </div>
                    
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Total Biaya</div>
                        <div class="text-lg font-black" style="color:var(--primary)"><?= e(money($order['price'])) ?></div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Jumlah Pesan</div>
                            <div class="text-sm font-bold text-gray-900"><?= number_format((int) $order['quantity'], 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Tersisa (Remains)</div>
                            <div class="text-sm font-bold text-gray-900"><?= number_format((int) $order['remains'], 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Start Count</div>
                            <div class="text-sm font-bold text-gray-900"><?= number_format((int) $order['start_count'], 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Ref. Provider</div>
                            <div class="text-sm font-medium text-gray-600 font-mono"><?= e($order['provider_ref_id'] ?? '-') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Info Target -->
                <div class="space-y-5">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100 pb-2">Informasi Target</h2>
                    
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Link / Username Target</div>
                        <div class="text-sm font-bold text-blue-600 bg-blue-50 px-3 py-2 rounded-lg break-all">
                            <?= e($order['target']) ?>
                        </div>
                    </div>

                    <?php if (!empty($order['username'])): ?>
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Username Tambahan</div>
                        <div class="text-sm font-medium text-gray-800 bg-gray-50 px-3 py-2 rounded-lg">
                            @<?= e($order['username']) ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($order['comments'])): ?>
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Komentar Kustom</div>
                        <div class="text-xs font-mono text-gray-700 bg-gray-50 border border-gray-100 px-3 py-2.5 rounded-lg whitespace-pre-wrap max-h-32 overflow-y-auto leading-relaxed">
                            <?= e(trim((string) $order['comments'])) ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Waktu Pemesanan</div>
                        <div class="text-sm font-medium text-gray-800">
                            <?= e(date('d F Y, H:i', strtotime((string)$order['created_at']))) ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Actions Footer -->
            <div class="bg-gray-50/80 p-6 border-t border-gray-100 flex flex-wrap items-center gap-3">
                <a href="/user/orders.php?action=detail&id=<?= (int) $order['id'] ?>&refresh=1" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-white border border-gray-200 text-gray-700 text-sm font-bold hover:bg-gray-50 transition-colors shadow-sm">
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Refresh Status
                </a>
                
                <?php if ((int) $order['service_refill'] === 1 && in_array(strtolower($order['status']), ['completed', 'partial'])): ?>
                    <form method="post" class="inline-block">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <button class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-bold transition-transform hover:-translate-y-0.5 shadow-md active:translate-y-0" style="background:var(--primary)">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                            Ajukan Refill
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php
    user_footer();
    exit;
}

// ==========================================
// HALAMAN LIST ORDER
// ==========================================
$status = (string) ($_GET['status'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$sql = 'SELECT o.*, s.name AS service_name, s.refill AS service_refill FROM orders o JOIN services s ON s.id = o.service_id WHERE o.user_id = :uid';
$params = [':uid' => $user['id']];
if ($status !== '') { $sql .= ' AND o.status = :status'; $params[':status'] = $status; }
if ($q !== '') { $sql .= multiSearch($q, [['s.name', 'like'], ['o.target', 'like'], ['o.id', 'eq']], 'q', $params); }
$sql .= ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$countSql = 'SELECT COUNT(*) AS c FROM orders o JOIN services s ON s.id = o.service_id WHERE o.user_id = :uid';
$countParams = [':uid' => $user['id']];
if ($status !== '') { $countSql .= ' AND o.status = :status'; $countParams[':status'] = $status; }
if ($q !== '') { $countSql .= multiSearch($q, [['s.name', 'like'], ['o.target', 'like'], ['o.id', 'eq']], 'c', $countParams); }
$totalStmt = $pdo->prepare($countSql);
$totalStmt->execute($countParams);
$total = (int) $totalStmt->fetch()['c'];
$totalPages = max(1, (int) ceil($total / $perPage));

user_header('Riwayat Order');
?>

<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 md:mb-8">
    <div>
        <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Riwayat Order</h1>
        <p class="text-sm text-gray-500 mt-1">Pantau dan kelola semua pesanan yang telah Anda buat.</p>
    </div>
    
    <!-- Search Bar -->
    <div class="w-full md:w-80 flex bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden focus-within:ring-2 focus-within:border-transparent transition-shadow" style="--tw-ring-color: var(--primary);">
        <div class="pl-3 flex items-center pointer-events-none">
            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
        </div>
        <input type="search" id="orderSearch" value="<?= e($q) ?>" placeholder="Cari ID, layanan, target..." 
               class="flex-1 w-full px-3 py-2.5 text-sm outline-none border-none bg-transparent">
        <button onclick="goSearch()" class="px-5 text-white text-sm font-bold transition-opacity hover:opacity-90 active:scale-95" style="background:var(--primary)">
            Cari
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 text-sm font-medium flex items-start gap-3">
        <svg class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <?= e($message) ?>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium flex items-start gap-3">
        <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <?= e($error) ?>
    </div>
<?php endif; ?>

<!-- Status Filter Chips -->
<div class="overflow-x-auto pb-4 mb-2 -mx-2 px-2 scrollbar-hide">
    <div class="flex flex-nowrap gap-2 w-max">
        <a href="/user/orders.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>" 
           class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap transition-all <?= $status === '' ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>"
           style="<?= $status === '' ? 'background:var(--primary)' : '' ?>">
            Semua
        </a>
        <?php foreach (['pending','processing','in_progress','partial','completed','canceled'] as $st): ?>
            <a href="/user/orders.php?status=<?= $st ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" 
               class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap capitalize transition-all <?= $status === $st ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>"
               style="<?= $status === $st ? 'background:var(--primary)' : '' ?>">
                <?= e(str_replace('_', ' ', $st)) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($q !== ''): ?>
    <div class="mb-4 text-sm text-gray-500 bg-blue-50 border border-blue-100 px-4 py-2.5 rounded-lg flex items-center justify-between">
        <span>Menampilkan hasil pencarian: <b class="text-gray-800">"<?= e($q) ?>"</b></span>
        <a href="/user/orders.php<?= $status !== '' ? '?status=' . e($status) : '' ?>" class="text-blue-600 font-bold hover:underline">Reset</a>
    </div>
<?php endif; ?>

<!-- Tabel Data -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden mb-6">
    <div class="overflow-x-auto w-full">
        <table class="w-full text-sm min-w-[900px]" data-multiselect="1">
            <thead class="bg-gray-50/80 text-left text-gray-500 uppercase tracking-wider text-xs border-b border-gray-100">
                <tr>
                    <th class="px-5 py-4 font-semibold">ID</th>
                    <th class="px-5 py-4 font-semibold">Layanan & Target</th>
                    <th class="px-5 py-4 font-semibold">Jml</th>
                    <th class="px-5 py-4 font-semibold">Harga</th>
                    <th class="px-5 py-4 font-semibold">Status</th>
                    <th class="px-5 py-4 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <div class="flex flex-col items-center justify-center text-gray-400">
                                <svg class="w-12 h-12 mb-3 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
                                <p class="text-sm font-medium">Tidak ada data order ditemukan.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                
                <?php foreach ($orders as $o): 
                    $theme = getStatusTheme((string) $o['status']);
                ?>
                <tr class="hover:bg-gray-50/70 transition-colors group">
                    <!-- ID -->
                    <td class="px-5 py-4 align-top" data-copy-key="id">
                        <span class="inline-block px-2 py-1 bg-gray-100 text-gray-600 rounded text-xs font-bold border border-gray-200">
                            #<?= (int) $o['id'] ?>
                        </span>
                    </td>
                    
                    <!-- Layanan & Target -->
                    <td class="px-5 py-4 align-top max-w-[280px]">
                        <div class="font-bold text-gray-800 text-sm mb-1 line-clamp-2" title="<?= e($o['service_name']) ?>" data-copy-key="service">
                            <?= e($o['service_name']) ?>
                        </div>
                        
                        <div class="bg-gray-50 border border-gray-100 rounded-md p-2 mt-2">
                            <div class="text-xs text-blue-600 font-medium truncate" data-copy-key="target" title="<?= e($o['target']) ?>">
                                <?= e($o['target']) ?>
                            </div>
                            
                            <?php if (!empty($o['username'])): ?>
                                <div class="text-[11px] text-gray-500 font-medium mt-1 truncate">
                                    <span class="text-gray-400">User:</span> @<?= e($o['username']) ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($o['comments'])): ?>
                                <div class="text-[11px] text-gray-500 font-medium mt-1 truncate" title="<?= e($o['comments']) ?>">
                                    <span class="text-gray-400">Komen:</span> <?= e(str_replace(["\r\n", "\n", "\r"], ' / ', (string) $o['comments'])) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </td>
                    
                    <!-- Jumlah -->
                    <td class="px-5 py-4 align-top font-semibold text-gray-700" data-copy-key="qty">
                        <?= number_format((int) $o['quantity'], 0, ',', '.') ?>
                    </td>
                    
                    <!-- Harga -->
                    <td class="px-5 py-4 align-top font-bold text-gray-900" data-copy-key="price">
                        <?= e(money($o['price'])) ?>
                    </td>
                    
                    <!-- Status -->
                    <td class="px-5 py-4 align-top">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider border <?= $theme['class'] ?>">
                            <?= e($o['status']) ?>
                        </span>
                    </td>
                    
                    <!-- Aksi -->
                    <td class="px-5 py-4 align-top text-right">
                        <a href="/user/orders.php?action=detail&id=<?= (int) $o['id'] ?>" class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-blue-600 font-bold text-xs bg-blue-50 hover:bg-blue-100 transition-colors">
                            Detail
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="flex items-center justify-center gap-1.5 mt-6 mb-8">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="/user/orders.php?page=<?= $i ?>&status=<?= e($status) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" 
           class="flex items-center justify-center min-w-[36px] h-9 px-2 rounded-lg text-sm font-bold transition-all <?= $i === $page ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>"
           style="<?= $i === $page ? 'background:var(--primary)' : '' ?>">
            <?= $i ?>
        </a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<style>
/* Utilities untuk Hide Scrollbar pada Filter Chip Kategori (Mobile) */
.scrollbar-hide::-webkit-scrollbar {
    display: none;
}
.scrollbar-hide {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>

<script>
function goSearch() {
    var q = (document.getElementById('orderSearch').value || '').trim();
    var url = '/user/orders.php?status=<?= e($status) ?>';
    if (q) url += '&q=' + encodeURIComponent(q);
    window.location.href = url;
}
document.getElementById('orderSearch').addEventListener('keydown', function (e) { 
    if (e.key === 'Enter') {
        e.preventDefault();
        goSearch(); 
    }
});
</script>

<?php
user_footer();