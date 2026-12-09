<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();
$uid = (int) $user['id'];

$from = trim((string) ($_GET['from'] ?? date('Y-m-01')));
$to = trim((string) ($_GET['to'] ?? date('Y-m-d')));

$dateFilter = ' AND o.created_at >= :from AND o.created_at <= :to';
$dateDepositFilter = ' AND d.created_at >= :from AND d.created_at <= :to';
$dateParams = [':from' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(o.price),0) AS total FROM orders o WHERE o.user_id = :uid" . $dateFilter);
$stmt->execute(array_merge([':uid' => $uid], $dateParams));
$orders = $stmt->fetch();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS c FROM deposits d WHERE d.user_id = :uid AND d.status = 'Success'" . $dateDepositFilter);
$stmt->execute(array_merge([':uid' => $uid], $dateParams));
$deposits = $stmt->fetch();

$stmt = $pdo->prepare("SELECT o.status, COUNT(*) AS c, COALESCE(SUM(o.price),0) AS total FROM orders o WHERE o.user_id = :uid" . $dateFilter . " GROUP BY o.status");
$stmt->execute(array_merge([':uid' => $uid], $dateParams));
$byStatus = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT DATE(o.created_at) AS d, COUNT(*) AS c, COALESCE(SUM(o.price),0) AS total FROM orders o WHERE o.user_id = :uid" . $dateFilter . " GROUP BY DATE(o.created_at) ORDER BY d ASC");
$stmt->execute(array_merge([':uid' => $uid], $dateParams));
$byDay = $stmt->fetchAll();
$byDayMap = [];
$maxDay = 1;
foreach ($byDay as $row) {
    $byDayMap[$row['d']] = ['c' => (int) $row['c'], 'total' => (float) $row['total']];
    $maxDay = max($maxDay, (int) $row['c']);
}

$stmt = $pdo->prepare("SELECT s.name, COUNT(*) AS c, COALESCE(SUM(o.price),0) AS total FROM orders o JOIN services s ON s.id = o.service_id WHERE o.user_id = :uid" . $dateFilter . " GROUP BY s.id, s.name ORDER BY total DESC LIMIT 5");
$stmt->execute(array_merge([':uid' => $uid], $dateParams));
$topServices = $stmt->fetchAll();

$maxSpend = 1;
foreach ($topServices as $ts) { $maxSpend = max($maxSpend, (int) $ts['total']); }

user_header('Laporan & Statistik');

// Helper Warna Status
$statusThemes = [
    'pending' => ['bg' => 'bg-amber-100', 'text' => 'text-amber-700', 'bar' => 'bg-amber-500'],
    'processing' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-700', 'bar' => 'bg-blue-500'],
    'in_progress' => ['bg' => 'bg-indigo-100', 'text' => 'text-indigo-700', 'bar' => 'bg-indigo-500'],
    'completed' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'bar' => 'bg-emerald-500'],
    'partial' => ['bg' => 'bg-purple-100', 'text' => 'text-purple-700', 'bar' => 'bg-purple-500'],
    'canceled' => ['bg' => 'bg-rose-100', 'text' => 'text-rose-700', 'bar' => 'bg-rose-500'],
];
?>

<div class="mb-6 md:mb-8">
    <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Laporan & Statistik</h1>
    <p class="text-sm text-gray-500 mt-1">Pantau aktivitas pesanan, tren, dan pengeluaran Anda.</p>
</div>

<!-- Filter Box (Responsive di HP) -->
<div class="bg-white p-5 md:p-6 rounded-2xl shadow-sm border border-gray-200 mb-6 md:mb-8">
    <form method="get" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 items-end">
        <div class="w-full">
            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Tanggal Mulai</label>
            <input type="date" name="from" value="<?= e($from) ?>" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
        </div>
        <div class="w-full">
            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Tanggal Akhir</label>
            <input type="date" name="to" value="<?= e($to) ?>" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
        </div>
        <div class="w-full sm:col-span-2 md:col-span-2 flex gap-2">
            <button class="flex-1 md:flex-none px-6 py-2.5 rounded-xl text-white text-sm font-bold shadow-md hover:-translate-y-0.5 active:translate-y-0 transition-all" style="background:var(--primary)">
                Terapkan Filter
            </button>
            <a href="/user/reports.php" class="flex-1 md:flex-none px-6 py-2.5 rounded-xl border border-gray-300 text-gray-700 text-sm font-bold bg-gray-50 hover:bg-gray-100 transition-colors flex items-center justify-center">
                Reset
            </a>
        </div>
    </form>
</div>

<!-- Statistik Utama (Grid Responsive) -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6 md:mb-8">
    <!-- Total Order -->
    <div class="bg-white p-5 md:p-6 rounded-2xl shadow-sm border border-gray-200 flex flex-col group hover:border-blue-300 transition-colors">
        <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path></svg>
        </div>
        <div class="text-sm font-medium text-gray-500 mb-1">Total Pesanan</div>
        <div class="text-2xl md:text-3xl font-black text-gray-900"><?= number_format((int) $orders['c'], 0, ',', '.') ?></div>
    </div>
    
    <!-- Total Belanja -->
    <div class="bg-white p-5 md:p-6 rounded-2xl shadow-sm border border-gray-200 flex flex-col group hover:border-indigo-300 transition-colors">
        <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
        </div>
        <div class="text-sm font-medium text-gray-500 mb-1">Total Pengeluaran</div>
        <div class="text-xl md:text-2xl font-black truncate" style="color:var(--primary)" title="<?= e(money($orders['total'])) ?>"><?= e(money($orders['total'])) ?></div>
    </div>
    
    <!-- Total Deposit -->
    <div class="bg-white p-5 md:p-6 rounded-2xl shadow-sm border border-gray-200 flex flex-col group hover:border-emerald-300 transition-colors">
        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <div class="text-sm font-medium text-gray-500 mb-1">Total Deposit <span class="text-xs text-gray-400 font-normal ml-1">(<?= (int) $deposits['c'] ?>x)</span></div>
        <div class="text-xl md:text-2xl font-black text-gray-900 truncate" title="<?= e(money($deposits['total'])) ?>"><?= e(money($deposits['total'])) ?></div>
    </div>
    
    <!-- Saldo Saat Ini -->
    <div class="bg-white p-5 md:p-6 rounded-2xl shadow-sm border border-gray-200 flex flex-col group hover:border-amber-300 transition-colors">
        <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
        </div>
        <div class="text-sm font-medium text-gray-500 mb-1">Sisa Saldo Aktif</div>
        <div class="text-xl md:text-2xl font-black text-gray-900 truncate" title="<?= e(money($user['balance'])) ?>"><?= e(money($user['balance'])) ?></div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6 md:mb-8">
    
    <!-- Bar Chart CSS (Order per Hari) -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 md:p-8 flex flex-col overflow-hidden">
        <h2 class="text-lg font-bold text-gray-800 mb-1">Aktivitas Harian</h2>
        <p class="text-xs text-gray-500 mb-6">Jumlah order dalam 14 hari terakhir hingga <?= e(date('d M', strtotime($to))) ?></p>
        
        <?php if ($byDay === []): ?>
            <div class="flex-1 flex flex-col items-center justify-center text-gray-400 py-10">
                <svg class="w-12 h-12 mb-3 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                <span class="text-sm">Belum ada aktivitas.</span>
            </div>
        <?php else: ?>
            <!-- Wrapper Scroll Horizontal untuk mobile agar tidak berdesakan -->
            <div class="overflow-x-auto pb-4 mt-auto">
                <!-- min-w-[450px] memastikan di layar HP terkecil pun bar chart tetap punya ruang bernapas -->
                <div class="min-w-[450px] h-48 flex items-end justify-between gap-2 border-b border-gray-100">
                    <?php for ($i = 13; $i >= 0; $i--): ?>
                        <?php 
                            $d = date('Y-m-d', strtotime($to . ' -' . $i . ' days')); 
                            $v = $byDayMap[$d] ?? ['c' => 0, 'total' => 0]; 
                            $pct = $maxDay > 0 ? max(5, round($v['c'] / $maxDay * 100)) : 5;
                        ?>
                        <div class="relative flex-1 flex flex-col items-center group cursor-crosshair h-full justify-end">
                            
                            <!-- Tooltip Hover -->
                            <div class="absolute bottom-full mb-2 opacity-0 group-hover:opacity-100 transition-opacity duration-200 bg-gray-900 text-white text-[10px] py-1.5 px-2.5 rounded-lg pointer-events-none whitespace-nowrap z-10 shadow-lg transform translate-y-1 group-hover:translate-y-0">
                                <div class="font-bold mb-0.5"><?= date('d M Y', strtotime($d)) ?></div>
                                <div><?= number_format((int) $v['c'], 0, ',', '.') ?> Order</div>
                                <div class="text-blue-300 font-mono mt-0.5"><?= e(money($v['total'])) ?></div>
                                <!-- Segitiga panah -->
                                <div class="absolute top-full left-1/2 -translate-x-1/2 border-[4px] border-transparent border-t-gray-900"></div>
                            </div>

                            <!-- Bar Data -->
                            <div class="w-full max-w-[24px] rounded-t-md transition-all duration-300 group-hover:brightness-110 shadow-sm <?= $v['c'] > 0 ? 'bg-gradient-to-t from-blue-600 to-blue-400' : 'bg-gray-100' ?>" style="height:<?= $pct ?>%;"></div>
                            
                            <!-- Tanggal Label -->
                            <div class="text-[10px] font-medium text-gray-400 mt-2 truncate w-full text-center">
                                <?= e(date('d/m', strtotime($d))) ?>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Order per Status -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 md:p-8">
        <h2 class="text-lg font-bold text-gray-800 mb-1">Distribusi Status Pesanan</h2>
        <p class="text-xs text-gray-500 mb-6">Persentase dan nominal pesanan berdasarkan statusnya.</p>
        
        <?php if ($byStatus === []): ?>
            <div class="flex-1 flex flex-col items-center justify-center text-gray-400 py-10">
                <svg class="w-12 h-12 mb-3 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span class="text-sm">Belum ada order.</span>
            </div>
        <?php else: ?>
            <div class="space-y-5">
                <?php foreach ($byStatus as $s): 
                    $pct = (int) $orders['c'] > 0 ? round((int) $s['c'] / (int) $orders['c'] * 100) : 0;
                    $theme = $statusThemes[strtolower($s['status'])] ?? ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'bar' => 'bg-gray-500'];
                ?>
                <div>
                    <div class="flex justify-between items-end mb-1.5">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider <?= $theme['bg'] ?> <?= $theme['text'] ?>">
                                <?= e($s['status']) ?>
                            </span>
                            <span class="text-sm font-semibold text-gray-700"><?= number_format((int) $s['c'], 0, ',', '.') ?>x</span>
                        </div>
                        <div class="text-sm font-bold text-gray-900"><?= e(money($s['total'])) ?></div>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2 overflow-hidden flex">
                        <div class="h-full rounded-full <?= $theme['bar'] ?> transition-all duration-1000" style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Layanan Terpopuler -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 md:p-8 mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h2 class="text-lg font-bold text-gray-800 mb-1">Layanan Terpopuler</h2>
            <p class="text-xs text-gray-500">Top 5 layanan dengan total pengeluaran tertinggi Anda.</p>
        </div>
        <div class="p-2 bg-blue-50 rounded-lg text-blue-600 hidden sm:block">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
        </div>
    </div>
    
    <?php if ($topServices === []): ?>
        <p class="text-sm text-gray-400 py-6 text-center border border-dashed border-gray-200 rounded-xl">Data pengeluaran layanan belum tersedia.</p>
    <?php else: ?>
        <div class="space-y-4">
            <?php foreach ($topServices as $i => $ts): 
                $pct = round((int) $ts['total'] / $maxSpend * 100);
            ?>
            <div class="group flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 bg-gray-50/50 hover:bg-gray-50 p-3.5 rounded-xl border border-transparent hover:border-gray-100 transition-colors">
                
                <div class="flex items-center gap-3 w-full sm:w-auto sm:flex-1 min-w-0 pr-0 sm:pr-4">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 font-black text-sm <?= $i === 0 ? 'bg-amber-100 text-amber-600' : ($i === 1 ? 'bg-gray-200 text-gray-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-gray-100 text-gray-400')) ?>">
                        #<?= $i + 1 ?>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-bold text-gray-800 truncate mb-1.5 group-hover:text-blue-600 transition-colors" title="<?= e($ts['name']) ?>">
                            <?= e($ts['name']) ?>
                        </div>
                        <!-- Progress Bar Minimalis -->
                        <div class="w-full bg-gray-200 rounded-full h-1.5 overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-1000 <?= $i === 0 ? 'bg-amber-500' : 'bg-blue-500' ?>" style="width:<?= $pct ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="text-left sm:text-right shrink-0 pl-11 sm:pl-0 mt-2 sm:mt-0">
                    <div class="text-sm font-black text-gray-900"><?= e(money($ts['total'])) ?></div>
                    <div class="text-[10px] font-semibold text-gray-400"><?= number_format((int)$ts['c'], 0, ',', '.') ?> Order</div>
                </div>

            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php
user_footer();