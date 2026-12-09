<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/OrderService.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$error = null;
$results = null;

$services = $pdo->query(
    'SELECT s.id, s.name, s.price, s.price_unit, c.name AS category
       FROM services s LEFT JOIN categories c ON c.id = s.category_id
      WHERE s.status = 1 ORDER BY c.sort ASC, s.id ASC'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $lines = trim((string) ($_POST['lines'] ?? ''));
    $defaultQuantity = (int) ($_POST['quantity'] ?? 0);
    if ($defaultQuantity <= 0) {
        $defaultQuantity = 100;
    }

    $items = [];
    foreach (preg_split('/\R/', $lines) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = explode('|', $line);
        $serviceId = (int) trim((string) ($parts[0] ?? ''));
        $target = trim((string) ($parts[1] ?? ''));
        $qty = isset($parts[2]) ? (int) trim($parts[2]) : $defaultQuantity;
        if ($serviceId > 0 && $target !== '') {
            $items[] = ['service_id' => $serviceId, 'target' => $target, 'quantity' => $qty];
        }
    }

    try {
        $results = (new OrderService())->createMassOrder((int) $user['id'], $items);
        logUser((int) $user['id'], 'mass order ' . count($results));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

user_header('Order Massal');
?>

<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 md:mb-8">
    <div>
        <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Order Massal</h1>
        <p class="text-sm text-gray-500 mt-1">Eksekusi banyak pesanan layanan sekaligus dalam satu kali klik.</p>
    </div>
    <a href="/user/order.php" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold text-gray-700 bg-white border border-gray-200 transition-all hover:bg-gray-50 hover:shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
        Order Satuan
    </a>
</div>

<?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium flex items-start gap-3">
        <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <?= e($error) ?>
    </div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-5 items-start">
    
    <!-- Kolom Form Order (Kiri) -->
    <form method="post" class="lg:col-span-3 bg-white rounded-2xl shadow-sm border border-gray-200 p-6 md:p-8 flex flex-col h-full">
        <?= Csrf::field() ?>
        
        <div class="mb-5 bg-blue-50/50 border border-blue-100 rounded-xl p-4 text-sm text-blue-800">
            <h3 class="font-bold flex items-center gap-2 mb-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Aturan Penulisan
            </h3>
            <p class="mb-2">Gunakan format ini untuk setiap baris pesanan:</p>
            <code class="block bg-blue-100/50 px-3 py-2 rounded text-blue-700 font-mono font-bold tracking-wide">ID_LAYANAN | LINK_TARGET | JUMLAH</code>
            <p class="mt-2 text-xs text-blue-600/80">Tips: Klik layanan di tabel sebelah kanan untuk langsung membuat formatnya secara otomatis.</p>
        </div>

        <div class="mb-6 flex-1 flex flex-col">
            <label class="block text-sm font-bold text-gray-700 mb-2">Daftar Order (Satu order per baris)</label>
            <div class="relative flex-1">
                <div class="absolute left-0 top-0 bottom-0 w-8 bg-gray-50 border-r border-gray-200 rounded-l-xl z-10 hidden sm:block"></div>
                <textarea name="lines" id="massLines" rows="12" required 
                          placeholder="Contoh:&#10;143 | @username_ig | 500&#10;25 | https://tiktok.com/@user/video/123 | 1000&#10;89 | @akun_lain | "
                          class="w-full pl-3 sm:pl-11 pr-4 py-3 border border-gray-300 rounded-xl font-mono text-sm leading-relaxed focus:ring-2 outline-none transition-shadow resize-y min-h-[250px]" 
                          style="--tw-ring-color: var(--primary);"></textarea>
            </div>
        </div>

        <div class="mb-8">
            <label class="block text-sm font-bold text-gray-700 mb-2">Jumlah (Quantity) Default</label>
            <p class="text-xs text-gray-500 mb-2">Dipakai jika kolom JUMLAH pada baris pesanan dikosongkan.</p>
            <input type="number" name="quantity" value="100" min="1" 
                   class="w-full sm:w-1/3 px-4 py-3 border border-gray-300 rounded-xl text-base font-bold focus:ring-2 outline-none transition-shadow" 
                   style="--tw-ring-color: var(--primary);">
        </div>

        <button type="submit" class="w-full mt-auto px-6 py-4 rounded-xl text-white text-base font-bold shadow-lg shadow-blue-500/30 hover:-translate-y-0.5 hover:shadow-xl active:translate-y-0 transition-all flex items-center justify-center gap-2" style="background:var(--primary)">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            Proses Pesanan Massal
        </button>
    </form>

    <!-- Kolom Cari Layanan (Kanan) -->
    <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden flex flex-col lg:h-[calc(100vh-12rem)] min-h-[500px] max-h-[800px]">
        
        <!-- Header & Search -->
        <div class="p-5 border-b border-gray-100 bg-gray-50/50">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-bold text-gray-800 flex items-center gap-2">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
                    Katalog Layanan
                </h2>
                <span class="text-[11px] font-bold text-blue-600 bg-blue-50 px-2 py-1 rounded-md" id="svcCount"><?= count($services) ?> Total</span>
            </div>
            
            <div class="relative mb-4">
                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input type="search" id="svcSearch" placeholder="Cari nama atau ID layanan..." 
                       class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" 
                       style="--tw-ring-color: var(--primary);">
            </div>
            
            <!-- Filter Kategori (Bisa discroll ke samping) -->
            <div class="overflow-x-auto pb-1 -mx-2 px-2 scrollbar-hide">
                <div id="svcFilters" class="flex flex-nowrap md:flex-wrap gap-2 w-max md:w-auto">
                    <!-- Chips akan dirender oleh JS di sini -->
                </div>
            </div>
        </div>

        <!-- Daftar Layanan (Scrollable) -->
        <div id="svcList" class="flex-1 overflow-y-auto divide-y divide-gray-50 bg-white">
            <?php foreach ($services as $s): ?>
            <button type="button" class="svc-row w-full text-left px-5 py-3 hover:bg-gray-50/80 transition-colors flex items-center gap-4 group" 
                    data-id="<?= (int) $s['id'] ?>" 
                    data-name="<?= e($s['name']) ?>" 
                    data-category="<?= e($s['category'] ?? 'General') ?>" 
                    data-price="<?= (float) $s['price'] ?>">
                
                <span class="text-xs font-black px-2 py-1.5 rounded-lg bg-gray-100 text-gray-500 group-hover:bg-blue-100 group-hover:text-blue-700 shrink-0 transition-colors w-12 text-center">
                    #<?= (int) $s['id'] ?>
                </span>
                
                <span class="flex-1 min-w-0 pr-2">
                    <span class="block text-sm font-bold text-gray-800 truncate mb-0.5 group-hover:text-blue-700 transition-colors"><?= e($s['name']) ?></span>
                    <span class="block text-[10px] uppercase tracking-wider font-semibold text-gray-400 truncate"><?= e($s['category'] ?? 'General') ?></span>
                </span>
                
                <span class="text-xs font-black shrink-0 whitespace-nowrap" style="color:var(--primary)">
                    <?= e(money($s['price'])) ?>
                    <?php if ((int) $s['price_unit'] > 1): ?>
                        <span class="text-[10px] font-medium text-gray-400 block text-right mt-0.5">/ <?= (int) $s['price_unit'] ?></span>
                    <?php endif; ?>
                </span>
            </button>
            <?php endforeach; ?>
            
            <!-- Empty State Search -->
            <div id="noResultState" class="hidden flex-col items-center justify-center p-8 text-center text-gray-400">
                <svg class="w-12 h-12 mb-3 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                <p class="text-sm font-medium text-gray-500">Layanan tidak ditemukan.</p>
                <p class="text-xs mt-1">Coba kata kunci atau pilih kategori lain.</p>
            </div>
        </div>
    </div>
</div>

<!-- Hasil Proses Order Massal -->
<?php if ($results !== null): ?>
<div class="mt-12" id="resultsArea">
    <div class="flex items-center gap-3 mb-6">
        <h2 class="text-xl font-bold text-gray-900">Hasil Pemrosesan Order</h2>
        <span class="px-2.5 py-1 rounded-md text-xs font-bold bg-blue-100 text-blue-700 border border-blue-200">
            <?= count($results) ?> Baris Diproses
        </span>
    </div>
    
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50/80 text-gray-500 text-xs uppercase tracking-wider border-b border-gray-100">
                    <tr>
                        <th class="px-6 py-4 font-bold">ID Layanan</th>
                        <th class="px-6 py-4 font-bold">Target URL / Username</th>
                        <th class="px-6 py-4 font-bold">Status / Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php foreach ($results as $r): ?>
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="px-6 py-4">
                            <span class="inline-block px-2 py-1 bg-gray-100 text-gray-700 rounded text-xs font-bold border border-gray-200">
                                #<?= e((string) ($r['service_id'] ?? '-')) ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 font-medium text-gray-700 max-w-xs truncate" title="<?= e((string) ($r['target'] ?? '')) ?>">
                            <?= e((string) ($r['target'] ?? '-')) ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php if (isset($r['error'])): ?>
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-100 text-xs font-bold">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <?= e($r['error']) ?>
                                </div>
                            <?php else: ?>
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                    Sukses — ID: <?= (int) $r['id'] ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
    // Scroll otomatis ke hasil jika ada
    document.getElementById('resultsArea')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>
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
const search = document.getElementById('svcSearch');
const countEl = document.getElementById('svcCount');
const filtersEl = document.getElementById('svcFilters');
const massLines = document.getElementById('massLines');
const rows = Array.from(document.querySelectorAll('.svc-row'));
const noResultState = document.getElementById('noResultState');

// Setup Filter Kategori
const cats = [...new Set(rows.map(r => r.dataset.category))].sort();
const catChips = {};

// Tambahkan opsi "Semua" di awal
const allChip = createChip('Semua Kategori', true);
filtersEl.appendChild(allChip);
catChips['__all__'] = allChip;

cats.forEach(c => {
    const chip = createChip(c, false);
    chip.dataset.cat = c;
    catChips[c] = chip;
    filtersEl.appendChild(chip);
});

function createChip(text, isActive) {
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.textContent = text;
    chip.className = 'whitespace-nowrap text-[11px] font-bold px-3 py-1.5 rounded-lg transition-colors border ';
    
    if (isActive) {
        chip.dataset.active = '1';
        chip.classList.add('bg-gray-800', 'text-white', 'border-gray-800');
        chip.classList.remove('bg-white', 'text-gray-600', 'border-gray-200', 'hover:bg-gray-50');
    } else {
        chip.dataset.active = '0';
        chip.classList.add('bg-white', 'text-gray-600', 'border-gray-200', 'hover:bg-gray-50');
    }
    
    chip.addEventListener('click', () => {
        // Reset all chips
        Object.values(catChips).forEach(x => { 
            x.dataset.active = '0'; 
            x.classList.remove('bg-gray-800', 'text-white', 'border-gray-800'); 
            x.classList.add('bg-white', 'text-gray-600', 'border-gray-200', 'hover:bg-gray-50'); 
        });
        
        // Set clicked chip to active
        chip.dataset.active = '1';
        chip.classList.remove('bg-white', 'text-gray-600', 'border-gray-200', 'hover:bg-gray-50');
        chip.classList.add('bg-gray-800', 'text-white', 'border-gray-800');
        
        render();
    });
    
    return chip;
}

function render() {
    const q = search.value.trim().toLowerCase();
    const words = q.split(/\s+/).filter(Boolean);
    
    // Cari kategori aktif (selain "__all__")
    let activeCat = null;
    const activeChipKey = Object.keys(catChips).find(k => catChips[k].dataset.active === '1');
    if (activeChipKey !== '__all__') {
        activeCat = activeChipKey;
    }
    
    let shown = 0;
    
    rows.forEach(r => {
        const catOk = !activeCat || r.dataset.category === activeCat;
        const text = (r.dataset.name + ' ' + r.dataset.id).toLowerCase();
        const wordsOk = words.length === 0 || words.every(w => text.includes(w) || r.dataset.id.startsWith(w));
        
        const show = catOk && wordsOk;
        r.classList.toggle('hidden', !show);
        if (show) shown++;
    });
    
    countEl.textContent = shown + ' Total';
    
    // Tampilkan Empty state jika tidak ada hasil
    if (shown === 0) {
        noResultState.classList.remove('hidden');
        noResultState.classList.add('flex');
    } else {
        noResultState.classList.add('hidden');
        noResultState.classList.remove('flex');
    }
}

search.addEventListener('input', render);

rows.forEach(r => {
    r.addEventListener('click', () => {
        const qty = document.querySelector('input[name="quantity"]');
        const defaultVal = qty ? (parseInt(qty.value || '100') || 100) : 100;
        
        // Alert/Prompt styling standar JS
        const target = prompt('Masukkan Link Target untuk:\n' + r.dataset.name + ' (#' + r.dataset.id + ')\n\nFormat otomatis ditambahkan.', '@username_atau_link');
        
        if (target === null || target.trim() === '') return;
        
        const line = r.dataset.id + ' | ' + target.trim() + ' | ' + defaultVal;
        
        // Tambahkan ke textarea
        const currentVal = massLines.value;
        if (currentVal.trim() === '') {
            massLines.value = line;
        } else {
            // Cek apakah baris terakhir kosong, jika ya tidak perlu double \n
            const endsWithNewline = currentVal.endsWith('\n');
            massLines.value = currentVal + (endsWithNewline ? '' : '\n') + line;
        }
        
        // Auto scroll ke bawah
        massLines.scrollTop = massLines.scrollHeight;
        massLines.focus();
        
        // Visual feedback kecil pada row yang diklik (Flash effect)
        const originalBg = r.style.backgroundColor;
        r.style.backgroundColor = 'var(--primary)';
        r.style.opacity = '0.2';
        setTimeout(() => {
            r.style.backgroundColor = originalBg;
            r.style.opacity = '1';
        }, 200);
    });
});
</script>

<?php
user_footer();