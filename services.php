<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$categorySlug = (string) ($_GET['category'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));

$sql = 'SELECT s.id, s.name, s.type, s.min, s.max, s.price, s.price_unit, s.refill, s.cancel, s.description, c.name AS category, c.slug AS cat_slug
          FROM services s LEFT JOIN categories c ON c.id = s.category_id
         WHERE s.status = 1';
$params = [];

if ($categorySlug !== '') {
    $sql .= ' AND c.slug = :cat';
    $params[':cat'] = $categorySlug;
}
if ($search !== '') {
    $sql .= ' AND (s.name LIKE :s1 OR s.description LIKE :s2)';
    $params[':s1'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
}

$sql .= ' ORDER BY s.id ASC';

$stmt = Database::pdo()->prepare($sql);
$stmt->execute($params);
$services = $stmt->fetchAll();

site_header('Daftar Layanan');
?>

<!-- Header Section -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Daftar Layanan</h1>
        <p class="text-sm text-gray-500 mt-1">Temukan dan pesan layanan sesuai kebutuhan Anda.</p>
    </div>
    
    <!-- Search Form -->
    <form method="get" class="flex w-full md:w-auto gap-2">
        <?php if ($categorySlug !== ''): ?>
            <input type="hidden" name="category" value="<?= e($categorySlug) ?>">
        <?php endif; ?>
        
        <div class="relative w-full md:w-64">
            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
            </svg>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari layanan..."
                   class="w-full pl-9 pr-4 py-2 border border-gray-300 rounded-lg text-sm outline-none transition-all duration-200 focus:border-transparent focus:ring-2"
                   style="--tw-ring-color: var(--primary);">
        </div>
        <button class="px-5 py-2 rounded-lg text-white text-sm font-medium transition-opacity hover:opacity-90 active:scale-95 whitespace-nowrap" style="background:var(--primary)">
            Cari
        </button>
    </form>
</div>

<!-- Table Section -->
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
    <!-- Wajib untuk horizontal scroll di Mobile -->
    <div class="overflow-x-auto w-full">
        <!-- min-w-[800px] memaksa tabel untuk scroll jika layar < 800px -->
        <table class="w-full text-sm min-w-[800px]">
            <thead class="bg-gray-50/80 border-b border-gray-100 text-left text-gray-500 uppercase tracking-wider text-xs">
                <tr>
                    <th class="px-5 py-4 font-semibold">Layanan</th>
                    <th class="px-5 py-4 font-semibold whitespace-nowrap">Min - Max</th>
                    <th class="px-5 py-4 font-semibold">Harga</th>
                    <th class="px-5 py-4 font-semibold">Refill</th>
                    <th class="px-5 py-4 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($services === []): ?>
                    <tr>
                        <td colspan="5" class="px-5 py-16 text-center">
                            <div class="flex flex-col items-center justify-center text-gray-400">
                                <svg class="w-12 h-12 mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path>
                                </svg>
                                <p class="text-base font-medium text-gray-500">Tidak ada layanan ditemukan.</p>
                                <p class="text-sm mt-1">Coba gunakan kata kunci pencarian yang lain.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($services as $s): ?>
                <tr class="hover:bg-gray-50/70 transition-colors duration-150">
                    <td class="px-5 py-4 whitespace-normal">
                        <div class="font-bold text-gray-800 mb-1.5"><?= e($s['name']) ?></div>
                        <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold tracking-wide bg-gray-100 text-gray-600 border border-gray-200">
                                <?= e($s['category'] ?? 'General') ?>
                            </span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold tracking-wide bg-blue-50 text-blue-600 border border-blue-100">
                                <?= e($s['type']) ?>
                            </span>
                        </div>
                        <?php if (!empty($s['description'])): ?>
                            <div class="text-xs text-gray-500 mt-1 line-clamp-2 max-w-lg leading-relaxed" title="<?= e($s['description']) ?>">
                                <?= e($s['description']) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    
                    <!-- Format angka untuk Min Max agar lebih mudah dibaca (opsional) -->
                    <td class="px-5 py-4 text-gray-600 font-medium whitespace-nowrap">
                        <?= number_format((int)$s['min'], 0, ',', '.') ?> - <?= number_format((int)$s['max'], 0, ',', '.') ?>
                    </td>
                    
                    <td class="px-5 py-4 whitespace-nowrap">
                        <div class="font-bold text-base" style="color:var(--primary)">
                            <?= e(money($s['price'])) ?>
                        </div>
                        <?php if ((int) $s['price_unit'] > 1): ?>
                            <div class="text-[11px] font-medium text-gray-400 mt-0.5">
                                per <?= number_format((int)$s['price_unit'], 0, ',', '.') ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    
                    <td class="px-5 py-4 whitespace-nowrap">
                        <?php if ((int) $s['refill']): ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-600 border border-emerald-100">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                Ya
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-600 border border-rose-100">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
                                Tidak
                            </span>
                        <?php endif; ?>
                    </td>
                    
                    <td class="px-5 py-4 text-right whitespace-nowrap">
                        <?php if (Auth::check()): ?>
                            <a href="/user/order.php?service=<?= (int) $s['id'] ?>" 
                               class="inline-block px-4 py-2 rounded-lg text-white text-sm font-semibold transition-transform hover:-translate-y-0.5 hover:shadow-md active:translate-y-0" 
                               style="background:var(--primary)">
                                Order
                            </a>
                        <?php else: ?>
                            <a href="/auth/login.php" 
                               class="inline-block px-4 py-2 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold transition-colors">
                                Login Order
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
site_footer();