<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();
$uid = (int) $user['id'];

$countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM orders WHERE user_id = :uid');
$countStmt->execute([':uid' => $uid]);
$totalOrders = (int) $countStmt->fetch()['c'];

$spentStmt = $pdo->prepare('SELECT COALESCE(SUM(price),0) AS t FROM orders WHERE user_id = :uid');
$spentStmt->execute([':uid' => $uid]);
$totalSpent = (float) $spentStmt->fetch()['t'];

$activeStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM orders WHERE user_id = :uid AND status IN ('pending','processing','in_progress','partial')");
$activeStmt->execute([':uid' => $uid]);
$activeOrders = (int) $activeStmt->fetch()['c'];

$depStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS t FROM deposits WHERE user_id = :uid AND status = 'Success'");
$depStmt->execute([':uid' => $uid]);
$totalDeposit = (float) $depStmt->fetch()['t'];

$newsStmt = $pdo->query("SELECT * FROM posts WHERE type = 'news' AND status = 1 AND show_popup = 1 ORDER BY created_at DESC LIMIT 1");
$newsPopup = $newsStmt->fetch();

$ordersStmt = $pdo->prepare(
    'SELECT o.*, s.name AS service_name FROM orders o JOIN services s ON s.id = o.service_id
      WHERE o.user_id = :uid ORDER BY o.id DESC LIMIT 8'
);
$ordersStmt->execute([':uid' => $uid]);
$recentOrders = $ordersStmt->fetchAll();

$pendingStmt = $pdo->prepare("SELECT * FROM deposits WHERE user_id = :uid AND status = 'Pending' ORDER BY id DESC LIMIT 3");
$pendingStmt->execute([':uid' => $uid]);
$pendingDeposits = $pendingStmt->fetchAll();

$quick = [
    ['/user/order.php', 'Buat Order', 'Order layanan baru', 'plus'],
    ['/user/mass-order.php', 'Order Massal', 'Banyak layanan sekali jalan', 'zap'],
    ['/user/deposit.php', 'Deposit', 'Isi saldo', 'wallet'],
    ['/user/orders.php', 'Riwayat', 'Lihat & filter order', 'package'],
    ['/user/reports.php', 'Laporan', 'Statistik & grafik', 'chart'],
    ['/user/api-docs.php', 'API Docs', 'Integrasi REST API', 'book'],
    ['/user/affiliate.php', 'Afiliasi', 'Komisi & referral', 'award'],
    ['/user/tickets.php', 'Tiket', 'Hubungi dukungan', 'message'],
];

// $stats array lama dipertahankan untuk kompatibilitas jika ada logic lain, 
// namun presentasinya diubah di bawah agar tidak redundant.
$stats = [
    ['Saldo', e(money($user['balance'])), 'wallet', 'Saldo siap pakai untuk order'],
    ['Total Order', (string) $totalOrders, 'package', 'Semua pesanan Anda'],
    ['Order Berjalan', (string) $activeOrders, 'refresh', 'Sedang diproses'],
    ['Total Belanja', e(money($totalSpent)), 'cart', 'Akumulasi pemakaian'],
];

user_header('Dashboard');
?>

<!-- Popup Berita -->
<?php if ($newsPopup !== false): ?>
<?php $dismissKey = 'news_dismiss_' . (int) $newsPopup['id']; ?>
<div id="newsPopup" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 transition-opacity">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md relative max-h-[85vh] flex flex-col overflow-hidden animate-in fade-in zoom-in duration-200">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
            <h2 class="text-lg font-extrabold text-gray-800" style="color:var(--primary)"><?= e($newsPopup['title']) ?></h2>
            <button onclick="dismissNews()" class="text-gray-400 hover:text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-full w-8 h-8 flex items-center justify-center transition-colors">&times;</button>
        </div>
        <div class="px-6 py-5 overflow-y-auto article-content">
            <?= renderContent((string) $newsPopup['content']) ?>
        </div>
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100">
            <button onclick="dismissNews()" class="w-full py-2.5 rounded-xl text-white text-sm font-bold transition-transform active:scale-95" style="background:var(--primary)">
                Mengerti & Tutup (<?= (int) $newsPopup['popup_dismiss_hours'] ?> Jam)
            </button>
        </div>
    </div>
</div>
<script>
function dismissNews() {
    document.getElementById('newsPopup').remove();
    var d = new Date();
    d.setTime(d.getTime() + (<?= (int) $newsPopup['popup_dismiss_hours'] ?> * 60 * 60 * 1000));
    document.cookie = "<?= $dismissKey ?>=1; expires=" + d.toUTCString() + "; path=/";
}
<?php if (isset($_COOKIE[$dismissKey])): ?>
document.getElementById('newsPopup')?.remove();
<?php endif; ?>
</script>
<?php endif; ?>

<!-- Banners -->
<?php
$banners = json_decode((string) setting('home_banners', ''), true);
if (is_array($banners) && count($banners) > 0): ?>
<div class="mb-6 grid grid-cols-1 gap-4">
    <?php foreach ($banners as $b): $img = trim((string) ($b['image'] ?? '')); if ($img === '') continue; $link = trim((string) ($b['link'] ?? '')); ?>
    <div class="relative overflow-hidden rounded-2xl shadow-sm border border-gray-100 bg-white max-h-48">
        <?php if ($link === ''): ?>
            <img src="<?= e($img) ?>" alt="Banner" class="w-full h-full object-cover">
        <?php else: ?>
            <a href="<?= e($link) ?>" target="_blank" rel="noopener" class="block w-full h-full">
                <img src="<?= e($img) ?>" alt="Banner" class="w-full h-full object-cover hover:scale-105 transition-transform duration-500">
            </a>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Pending Deposit Alert -->
<?php if ($pendingDeposits !== []): ?>
<div class="mb-6 flex items-center gap-3 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-sm text-amber-800 shadow-sm">
    <div class="w-8 h-8 rounded-full bg-amber-100 flex items-center justify-center shrink-0">
        <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
    </div>
    <div class="flex-1">
        <span class="font-bold">Menunggu Pembayaran:</span>
        <?php foreach ($pendingDeposits as $i => $d): ?>
            <a href="/user/deposit.php?view=<?= (int) $d['id'] ?>" class="inline-flex items-center gap-1 hover:text-amber-900 transition-colors">
                <span class="underline decoration-amber-300 underline-offset-2 font-medium">#<?= (int) $d['id'] ?> (<?= e(money($d['amount'])) ?>)</span>
            </a><?= $i < count($pendingDeposits) - 1 ? ' <span class="text-amber-300">|</span> ' : '' ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Main Dashboard Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    
    <!-- Hero / Saldo (Kiri, Mengambil 2 Kolom di Desktop) -->
    <div class="lg:col-span-2 flex flex-col justify-between rounded-2xl p-6 md:p-8 text-white relative overflow-hidden shadow-lg" style="background: linear-gradient(135deg, var(--primary), #3b82f6);">
        <!-- Dekorasi Background -->
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-32 h-32 bg-white opacity-10 rounded-full blur-2xl"></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-24 h-24 bg-white opacity-10 rounded-full blur-xl"></div>
        <div class="absolute inset-0 opacity-[0.15]" style="background-image:radial-gradient(circle at 2px 2px, white 1px, transparent 0); background-size:24px 24px;"></div>
        
        <div class="relative z-10 flex flex-col md:flex-row md:items-end justify-between gap-6">
            <div>
                <p class="text-white/80 text-sm font-medium mb-1">Total Saldo Aktif</p>
                <h2 class="text-4xl md:text-5xl font-black tracking-tight mb-2 drop-shadow-sm">
                    <?= e(money($user['balance'])) ?>
                </h2>
                <p class="text-white/70 text-xs flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                    Total Deposit: <?= e(money($totalDeposit)) ?>
                </p>
            </div>
            
            <div class="flex items-center gap-3 w-full md:w-auto">
                <a href="/user/deposit.php" class="flex-1 md:flex-none text-center px-6 py-3 bg-white/20 hover:bg-white/30 backdrop-blur-md border border-white/30 text-white rounded-xl text-sm font-bold transition-all">
                    Isi Saldo
                </a>
                <a href="/user/order.php" class="flex-1 md:flex-none text-center px-6 py-3 bg-white text-blue-600 rounded-xl text-sm font-bold shadow-lg shadow-black/10 hover:shadow-xl hover:-translate-y-0.5 transition-all">
                    Buat Order
                </a>
            </div>
        </div>
    </div>

    <!-- Unified Stats (Kanan) -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 flex flex-col divide-y divide-gray-100">
        <div class="p-5 flex items-center gap-4 hover:bg-gray-50/50 transition-colors">
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path></svg>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Total Pesanan</p>
                <p class="text-xl font-bold text-gray-800"><?= number_format($totalOrders, 0, ',', '.') ?></p>
            </div>
        </div>
        
        <div class="p-5 flex items-center gap-4 hover:bg-gray-50/50 transition-colors">
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Order Berjalan</p>
                <p class="text-xl font-bold text-gray-800"><?= number_format($activeOrders, 0, ',', '.') ?></p>
            </div>
        </div>

        <div class="p-5 flex items-center gap-4 hover:bg-gray-50/50 transition-colors">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
            </div>
            <div>
                <p class="text-sm text-gray-500 font-medium">Total Belanja</p>
                <p class="text-xl font-bold text-gray-800"><?= e(money($totalSpent)) ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Quick Access Menu (Icon Grid tanpa kotak-kotak besar) -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mb-8">
    <h3 class="text-sm font-bold text-gray-800 mb-5 flex items-center gap-2">
        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
        Akses Cepat
    </h3>
    <div class="grid grid-cols-4 md:grid-cols-8 gap-y-6 gap-x-2">
        <?php foreach ($quick as $q): ?>
        <a href="<?= $q[0] ?>" class="group flex flex-col items-center text-center">
            <div class="w-12 h-12 rounded-2xl bg-gray-50 text-gray-500 flex items-center justify-center mb-2.5 group-hover:bg-blue-50 group-hover:text-blue-600 group-hover:scale-110 transition-all duration-200">
                <?= icon($q[3], 'w-5 h-5') ?>
            </div>
            <span class="text-xs font-semibold text-gray-700 group-hover:text-blue-600 transition-colors leading-tight"><?= e($q[1]) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Tabel Order Terbaru -->
<div class="mb-8 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col">
    <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between bg-gray-50/30">
        <h2 class="text-base font-bold text-gray-800 flex items-center gap-2">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
            Order Terbaru
        </h2>
        <a href="/user/orders.php" class="text-xs font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-lg transition-colors">
            Lihat Semua
        </a>
    </div>
    
    <div class="overflow-x-auto w-full">
        <table class="w-full text-sm min-w-[700px]">
            <thead class="bg-gray-50/80 text-left text-gray-500 text-xs uppercase tracking-wider border-b border-gray-100">
                <tr>
                    <th class="px-6 py-4 font-semibold">Layanan</th>
                    <th class="px-6 py-4 font-semibold">Target</th>
                    <th class="px-6 py-4 font-semibold">Jml</th>
                    <th class="px-6 py-4 font-semibold">Status</th>
                    <th class="px-6 py-4 font-semibold">Tanggal</th>
                    <th class="px-6 py-4 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php if ($recentOrders === []): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center text-gray-400">
                                <svg class="w-12 h-12 mb-3 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
                                <p class="text-sm">Belum ada aktivitas pesanan.</p>
                                <a href="/user/order.php" class="mt-2 text-blue-600 font-semibold hover:underline text-sm">Buat order pertama Anda</a>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                
                <?php foreach ($recentOrders as $o): ?>
                <tr class="hover:bg-gray-50/70 transition-colors group">
                    <td class="px-6 py-4 max-w-[250px]">
                        <div class="font-semibold text-gray-800 truncate" title="<?= e($o['service_name']) ?>">
                            <?= e($o['service_name']) ?>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="text-gray-500 truncate max-w-[150px]" title="<?= e($o['target']) ?>">
                            <?= e($o['target']) ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 font-medium text-gray-700">
                        <?= number_format((int)$o['quantity'], 0, ',', '.') ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php
                            $statusColors = [
                                'completed' => 'bg-emerald-50 text-emerald-600 border-emerald-100',
                                'processing' => 'bg-blue-50 text-blue-600 border-blue-100',
                                'pending' => 'bg-amber-50 text-amber-600 border-amber-100',
                                'canceled' => 'bg-rose-50 text-rose-600 border-rose-100',
                                'partial' => 'bg-purple-50 text-purple-600 border-purple-100'
                            ];
                            $sColor = $statusColors[strtolower($o['status'])] ?? 'bg-gray-100 text-gray-600 border-gray-200';
                        ?>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider border <?= $sColor ?>">
                            <?= e($o['status']) ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-xs text-gray-500 font-medium">
                        <?= e(date('d M Y, H:i', strtotime((string)$o['created_at']))) ?>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <a href="/user/orders.php?action=detail&id=<?= (int) $o['id'] ?>" class="inline-flex items-center justify-center p-2 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-blue-50 transition-colors" title="Lihat Detail">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
user_footer();