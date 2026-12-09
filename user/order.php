<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/OrderService.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$error = null;
$preselectedServiceId = (int) ($_GET['service'] ?? 0);
$orderService = new OrderService();

$services = $pdo->query(
    'SELECT s.id, s.name, s.price, s.price_unit, s.min, s.max, s.refill, s.cancel, s.refill_days,
            s.type, s.description, c.id AS category_id, c.name AS category
       FROM services s LEFT JOIN categories c ON c.id = s.category_id
      WHERE s.status = 1 ORDER BY c.sort ASC, s.id ASC'
)->fetchAll();

function userServicePrice(int $userId, int $serviceId, int $priceUnit, OrderService $orderService): float
{
    return $orderService->resolveUserPrice($userId, $serviceId) / max(1, $priceUnit);
}

// Susun daftar kategori + data layanan untuk JS
$categoriesMap = [];
$servicesForJs = [];
foreach ($services as $s) {
    $catId = (int) ($s['category_id'] ?? 0);
    $catName = ($s['category'] ?? '') !== '' ? $s['category'] : 'Lainnya';
    if (!isset($categoriesMap[$catId])) {
        $categoriesMap[$catId] = $catName;
    }
    $price = userServicePrice($user['id'], (int) $s['id'], (int) $s['price_unit'], $orderService);
    $unit = (int) $s['price_unit'];
    $label = '[#' . (int) $s['id'] . '] ' . $s['name'] . ' - ' . money($s['price']) . ($unit > 1 ? ' / ' . $unit : '');
    $servicesForJs[] = [
        'id' => (int) $s['id'],
        'category_id' => $catId,
        'category_name' => $catName,
        'label' => $label,
        'name' => $s['name'],
        'price' => $price,
        'unit' => $unit,
        'min' => (int) $s['min'],
        'max' => (int) $s['max'],
        'refill' => (int) $s['refill'],
        'cancel' => (int) $s['cancel'],
        'type' => (string) $s['type'],
        'desc' => (string) ($s['description'] ?? ''),
    ];
}
$preselectedCategoryId = 0;
foreach ($servicesForJs as $sv) {
    if ($sv['id'] === $preselectedServiceId) {
        $preselectedCategoryId = $sv['category_id'];
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $serviceId = (int) ($_POST['service_id'] ?? 0);
    $target = trim((string) ($_POST['target'] ?? ''));
    $quantity = (int) ($_POST['quantity'] ?? 0);
    $comments = trim((string) ($_POST['comments'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));

    try {
        $custom = [];
        if ($comments !== '') {
            $custom['comments'] = $comments;
        }
        if ($username !== '') {
            $custom['username'] = $username;
        }
        $order = (new OrderService())->createOrder($user['id'], $serviceId, $target, $quantity, null, null, null, 'web', $custom);
        flash('success', 'Order #' . $order['id'] . ' berhasil dibuat.');
        logUser((int) $user['id'], 'order created #' . $order['id']);
        redirect('/user/orders.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

user_header('Buat Order');
?>

<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 md:mb-8">
    <div>
        <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Buat Order Baru</h1>
        <p class="text-sm text-gray-500 mt-1">Pilih layanan dan isi detail target pesanan Anda.</p>
    </div>
    <a href="/user/mass-order.php" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold text-white transition-transform hover:-translate-y-0.5 hover:shadow-lg active:translate-y-0" style="background:var(--primary)">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
        Order Massal
    </a>
</div>

<?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium flex items-start gap-3">
        <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <?= e($error) ?>
    </div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3 xl:grid-cols-3 items-start">
    
    <!-- Kolom Form Utama -->
    <form method="post" class="lg:col-span-2 space-y-6" id="orderForm">
        <?= Csrf::field() ?>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 md:p-8">
            <h2 class="text-lg font-bold text-gray-800 mb-5 flex items-center gap-2 border-b border-gray-100 pb-4">
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                Pilih Layanan
            </h2>

            <div class="mb-5">
                <label class="block text-sm font-bold text-gray-700 mb-2">Cari Cepat</label>
                <div class="relative">
                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </span>
                    <input type="search" id="fastSearch" placeholder="Ketik nama, ID, atau kata kunci layanan..."
                           class="w-full pl-11 pr-4 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-5">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Kategori</label>
                    <select id="categorySelect" data-plain class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm outline-none">
                        <option value="">-- Pilih kategori --</option>
                        <?php foreach ($categoriesMap as $cid => $cname): ?>
                            <option value="<?= (int) $cid ?>" <?= $cid === $preselectedCategoryId ? 'selected' : '' ?>><?= e($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Layanan</label>
                    <select name="service_id" id="serviceSelect" required data-plain class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm outline-none">
                        <option value="">-- Pilih layanan --</option>
                    </select>
                </div>
            </div>

            <!-- Detail Deskripsi Layanan -->
            <div id="serviceInfo" class="mb-2 <?= $preselectedServiceId > 0 ? '' : 'hidden' ?>">
                <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-5 md:p-6 transition-all duration-300">
                    <h3 class="text-base md:text-lg font-bold text-gray-900 mb-3 leading-tight" id="infoName"></h3>
                    <div class="flex flex-wrap items-center gap-2 mb-4" id="infoMeta"></div>
                    
                    <!-- Box Deskripsi -->
                    <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
                        <h4 class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Deskripsi Layanan:</h4>
                        <div class="text-sm text-gray-700 leading-relaxed whitespace-pre-wrap font-medium" id="infoDesc"></div>
                    </div>
                </div>
            </div>
            
            <!-- Insight Layanan -->
            <div id="serviceInsight" class="mb-2 hidden"></div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 md:p-8">
            <h2 class="text-lg font-bold text-gray-800 mb-5 flex items-center gap-2 border-b border-gray-100 pb-4">
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                Detail Target
            </h2>

            <div class="mb-5">
                <label class="block text-sm font-bold text-gray-700 mb-2">Target (Username / Link)</label>
                <input type="text" name="target" required placeholder="Contoh: @username atau https://instagram.com/..."
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
            </div>

            <div class="mb-5 hidden" id="usernameBlock">
                <label class="block text-sm font-bold text-gray-700 mb-2">Username Tambahan</label>
                <input type="text" name="username" id="username" placeholder="Username pemilik komentar"
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
            </div>

            <div class="mb-5 hidden" id="commentBlock">
                <label class="block text-sm font-bold text-gray-700 mb-2 flex justify-between items-end">
                    <span>Komentar Kustom</span>
                    <span class="text-xs font-medium text-blue-600 bg-blue-50 px-2 py-1 rounded">1 Baris = 1 Jumlah</span>
                </label>
                <textarea name="comments" id="comments" rows="6"
                          placeholder="Masukkan satu komentar per baris..." 
                          class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 outline-none transition-shadow leading-relaxed"></textarea>
                <p class="text-sm font-medium text-gray-500 mt-2">Terhitung: <b id="commentCount" class="text-gray-900">0</b> baris komentar.</p>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-bold text-gray-700 mb-2">Jumlah Pesanan</label>
                <input type="number" name="quantity" id="qty" min="1" required value="100"
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl text-base font-bold focus:ring-2 outline-none transition-shadow" style="--tw-ring-color: var(--primary);">
                <p class="text-sm font-medium text-gray-500 mt-2" id="qtyHint"></p>
            </div>

            <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 mb-6">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-sm font-bold text-gray-500">Harga Per Unit</span>
                    <span class="text-sm font-bold text-gray-900" id="priceDisplay">-</span>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-gray-200">
                    <span class="text-base font-bold text-gray-700">Total Bayar</span>
                    <span class="text-xl md:text-2xl font-black" id="totalDisplay" style="color:var(--primary)">-</span>
                </div>
            </div>

            <button type="submit" class="w-full px-6 py-4 rounded-xl text-white text-base font-bold shadow-lg shadow-blue-500/30 hover:-translate-y-0.5 hover:shadow-xl active:translate-y-0 transition-all flex items-center justify-center gap-2" style="background:var(--primary)">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Buat Pesanan Sekarang
            </button>
        </div>
    </form>

    <!-- Sidebar -->
    <aside class="lg:col-span-1 space-y-6">
        
        <!-- Accordion Informasi (DIPISAH) -->
        <?php
        $orderInfos = json_decode((string) setting('order_info', ''), true);
        if (is_array($orderInfos) && $orderInfos !== []): ?>
        <div>
            <h3 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2 uppercase tracking-wider">
                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Informasi Penting
            </h3>
            
            <div class="space-y-3">
                <?php foreach ($orderInfos as $oi): $title = trim((string) ($oi['title'] ?? '')); if ($title === '') continue; ?>
                <!-- Tiap detail dipisah dalam kotak rounded yang berdiri sendiri -->
                <details class="group bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <summary class="px-5 py-4 text-sm font-bold cursor-pointer flex items-center justify-between text-gray-700 bg-gray-50/50 hover:bg-gray-100 transition-colors">
                        <span><?= e($title) ?></span>
                        <span class="text-gray-400 transform transition-transform duration-200 group-open:rotate-180">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </span>
                    </summary>
                    <div class="px-5 py-4 border-t border-gray-100 text-sm text-gray-600 leading-relaxed bg-white font-medium">
                        <?= renderContent((string) ($oi['content'] ?? '')) ?>
                    </div>
                </details>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Banner Order Massal -->
        <a href="/user/mass-order.php" class="block bg-gradient-to-br from-indigo-500 to-blue-600 rounded-2xl shadow-lg p-1 transition-transform hover:-translate-y-1 hover:shadow-xl">
            <div class="bg-white rounded-xl p-5 flex items-start gap-4 h-full">
                <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-600 shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                </div>
                <div>
                    <h4 class="font-bold text-gray-900 text-base mb-1">Coba Order Massal</h4>
                    <p class="text-sm text-gray-500 leading-relaxed">Lebih cepat mengeksekusi banyak pesanan sekaligus dalam satu klik.</p>
                </div>
            </div>
        </a>
    </aside>
</div>

<script>
const SERVICES = <?= json_encode($servicesForJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const PRESELECTED_ID = <?= (int) $preselectedServiceId ?>;
const SERVICES_BY_ID = {};
SERVICES.forEach(function (s) { SERVICES_BY_ID[String(s.id)] = s; });

const categoryEl = document.getElementById('categorySelect');
const serviceEl = document.getElementById('serviceSelect');
const fastSearchEl = document.getElementById('fastSearch');
const qty = document.getElementById('qty');
const info = document.getElementById('serviceInfo');
let unitPrice = 0;

function optionRender(data, escape) {
    return '<div class="py-1 px-1">'
        + '<div class="text-[10px] uppercase tracking-wider font-extrabold mb-0.5" style="color:var(--primary)">' + escape(data.category_name) + '</div>'
        + '<div class="text-sm text-gray-800 font-medium">' + escape(data.label) + '</div>'
        + '</div>';
}

const categoryTS = new TomSelect(categoryEl, {
    maxOptions: null,
    placeholder: 'Pilih kategori layanan...',
    render: {
        no_results: function (data, escape) { return '<div class="p-3 text-sm text-gray-500">Kategori tidak ditemukan</div>'; },
    },
});

const serviceTS = new TomSelect(serviceEl, {
    valueField: 'id',
    labelField: 'label',
    searchField: ['label', 'name'],
    options: [],
    maxOptions: null,
    placeholder: 'Pilih kategori dahulu, atau gunakan Cari Cepat...',
    render: {
        option: optionRender,
        item: function (data, escape) { return '<div class="font-medium text-gray-800">' + escape(data.label) + '</div>'; },
        no_results: function (data, escape) {
            return '<div class="p-3 text-sm text-gray-500">Tidak ditemukan untuk "' + escape(data.input) + '"</div>';
        },
    },
});

function setServicePlaceholder(text) {
    serviceTS.settings.placeholder = text;
    if (serviceTS.control_input) serviceTS.control_input.placeholder = text;
}

function fillServiceOptions(items) {
    serviceTS.clear(true);
    serviceTS.clearOptions();
    items.forEach(function (s) { serviceTS.addOption(s); });
    serviceTS.refreshOptions(false);
}

function onCategoryChange() {
    const val = categoryTS.getValue();
    if (!val) {
        fillServiceOptions([]);
        setServicePlaceholder('Pilih kategori dahulu, atau gunakan Cari Cepat...');
        recalc();
        return;
    }
    const items = SERVICES.filter(function (s) { return String(s.category_id) === String(val); });
    fillServiceOptions(items);
    setServicePlaceholder(items.length ? 'Pilih layanan (' + items.length + ')...' : 'Tidak ada layanan');
    recalc();
}
categoryTS.on('change', onCategoryChange);

let fastSearchTimer = null;
fastSearchEl.addEventListener('input', function () {
    clearTimeout(fastSearchTimer);
    fastSearchTimer = setTimeout(runFastSearch, 150);
});

function runFastSearch() {
    const q = fastSearchEl.value.trim().toLowerCase();
    if (q === '') return;
    const words = q.split(/\s+/).filter(Boolean);
    const matches = SERVICES.filter(function (s) {
        const hay = (s.label + ' ' + s.name).toLowerCase();
        return String(s.id) === q || words.every(function (w) { return hay.includes(w); });
    }).sort(function (a, b) { return a.price - b.price; }).slice(0, 300);

    categoryTS.setValue('', true);
    fillServiceOptions(matches);
    setServicePlaceholder(matches.length ? matches.length + ' layanan ditemukan (pilih di bawah)' : 'Tidak ditemukan.');
    recalc();
}

function openServiceIfHasResults() {
    if (fastSearchEl.value.trim() !== '' && serviceTS.options && Object.keys(serviceTS.options).length > 0) {
        serviceTS.open();
    }
}
fastSearchEl.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); openServiceIfHasResults(); }
});

const commentBox = document.getElementById('commentBlock');
const comments = document.getElementById('comments');
const commentCount = document.getElementById('commentCount');
const usernameBlock = document.getElementById('usernameBlock');

function countCommentLines() {
    const text = comments.value.split(/\r?\n/);
    let c = 0;
    text.forEach(function (line) {
        if (line.trim() !== '') c++;
    });
    return c;
}

function recalc() {
    const id = serviceTS.getValue();
    const s = id ? SERVICES_BY_ID[String(id)] : null;
    unitPrice = s ? s.price : 0;
    const isComment = s ? s.type === 'custom_comments' : false;
    const isCommentLikes = s ? s.type === 'comment_likes' : false;

    if (isComment) {
        commentBox.classList.remove('hidden');
        qty.readOnly = true;
        qty.required = false;
        qty.classList.add('bg-gray-50');
        const lines = countCommentLines();
        commentCount.textContent = lines;
        qty.value = lines;
    } else {
        commentBox.classList.add('hidden');
        qty.readOnly = false;
        qty.required = true;
        qty.classList.remove('bg-gray-50');
    }

    if (isCommentLikes) {
        usernameBlock.classList.remove('hidden');
    } else {
        usernameBlock.classList.add('hidden');
    }

    let n = parseInt(qty.value || 0);

    // 1. SET LIMIT & VALIDASI DULU SEBELUM HITUNG TOTAL
    qty.min = s ? (s.min || 1) : 1;
    qty.max = s ? (s.max || '') : '';
    
    if (s) {
        const mn = s.min || 0, mx = s.max || 0;
        document.getElementById('qtyHint').innerHTML = 
            '<span class="px-2 py-1 bg-gray-100 rounded text-gray-600 mr-2">Min: <b>' + formatNum(mn || 1) + '</b></span>' +
            '<span class="px-2 py-1 bg-gray-100 rounded text-gray-600">Max: <b>' + formatNum(mx || 0) + '</b></span>';
            
        if (!isComment) {
            // Jika user ngetik melebihi max, paksa ke max dan update nilai 'n'
            if (mx && n > mx) {
                qty.value = mx;
                n = mx; 
            }
            // Jika kurang dari min (dan kotak tidak kosong), paksa ke min dan update nilai 'n'
            if (n < mn && qty.value !== '') {
                qty.value = mn;
                n = mn; 
            }
        }
    } else {
        document.getElementById('qtyHint').innerHTML = '';
    }

    // 2. BARU HITUNG TOTAL BERDASARKAN NILAI 'N' YANG SUDAH BENAR
    const total = unitPrice * n;
    const unit = s ? s.unit : 1;
    const perUnit = unit > 1 ? ' / ' + formatNum(unit) : ' / unit';

    document.getElementById('priceDisplay').textContent = formatIDR(unitPrice * unit) + perUnit;
    document.getElementById('totalDisplay').textContent = formatIDR(total);

    // Render Data Layanan (Deskripsi, Badge)
    if (s) {
        document.getElementById('infoName').textContent = s.name;
        
        const chips = [];
        if (s.refill === 1) {
            chips.push('<span class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-700"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg> Tersedia Refill</span>');
        } else {
            chips.push('<span class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-xs font-bold bg-rose-50 text-rose-600"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path></svg> No Refill</span>');
        }
        
        if (s.cancel === 1) {
            chips.push('<span class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-xs font-bold bg-blue-100 text-blue-700">Bisa Dibatalkan (Cancel)</span>');
        }
        
        document.getElementById('infoMeta').innerHTML = chips.join('');
        
        const d = document.getElementById('infoDesc');
        if (s.desc && s.desc.trim() !== '') { 
            d.innerHTML = s.desc; 
            d.parentElement.classList.remove('hidden'); 
        } else { 
            d.parentElement.classList.add('hidden'); 
        }
        
        info.classList.remove('hidden');
        loadInsight(parseInt(id || 0));
    } else {
        info.classList.add('hidden');
        loadInsight(0);
    }
}

let insightAbort = null;
function loadInsight(serviceId) {
    const box = document.getElementById('serviceInsight');
    if (!serviceId) { box.classList.add('hidden'); box.innerHTML = ''; return; }
    if (insightAbort) insightAbort.abort();
    const ac = new AbortController();
    insightAbort = ac;
    box.classList.remove('hidden');
    
    // Skeleton Loading
    box.innerHTML = '<div class="bg-gray-50 border border-gray-100 rounded-xl p-5 animate-pulse"><div class="h-4 bg-gray-200 rounded w-1/4 mb-4"></div><div class="grid grid-cols-2 md:grid-cols-4 gap-3"><div class="h-16 bg-gray-200 rounded-lg"></div><div class="h-16 bg-gray-200 rounded-lg"></div><div class="h-16 bg-gray-200 rounded-lg"></div><div class="h-16 bg-gray-200 rounded-lg"></div></div></div>';
    
    fetch('/user/service-insight?service_id=' + encodeURIComponent(serviceId), { signal: ac.signal })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.error) { box.classList.add('hidden'); box.innerHTML = ''; return; }
            renderInsight(d);
        })
        .catch(function () { if (!ac.signal.aborted) { box.classList.add('hidden'); box.innerHTML = ''; } });
}

function fmtDur(sec) {
    const s = Math.max(0, sec | 0);
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), d = s % 60;
    if (h > 0) return h + ' Jam ' + m + ' Menit';
    if (m > 0) return m + ' Menit ' + d + ' Detik';
    return d + ' Detik';
}

function fmtDate(v) {
    if (!v) return '-';
    return new Date(v.replace(' ', 'T')).toLocaleString('id-ID', {
        day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false
    });
}

function renderInsight(d) {
    const box = document.getElementById('serviceInsight');
    
    let html = '<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">'
        + '<div class="px-5 py-4 border-b border-gray-50 bg-gray-50/50 flex justify-between items-center">'
        + '<h3 class="font-bold text-gray-800 text-sm">Statistik Performa Layanan</h3>'
        + '<span class="text-xs font-medium text-gray-500 bg-white px-2.5 py-1 rounded border border-gray-100 flex items-center gap-1"><svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg> Rata-rata Proses: <b class="text-gray-900">' + fmtDur(d.avg_duration) + '</b></span>'
        + '</div>'
        
        + '<div class="p-5">'
        + '<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">'
        + '<div class="bg-gray-50 rounded-xl p-3 border border-gray-100"><div class="text-[11px] text-gray-500 font-bold uppercase mb-1">Total Order</div><div class="font-black text-lg text-gray-800">' + formatNum(d.total_orders) + '</div></div>'
        + '<div class="bg-emerald-50/50 rounded-xl p-3 border border-emerald-100"><div class="text-[11px] text-emerald-600 font-bold uppercase mb-1">Success Rate</div><div class="font-black text-lg text-emerald-700">' + d.success_rate + '% <span class="text-xs font-medium text-emerald-600/70">(' + formatNum(d.completed) + ')</span></div></div>'
        + '<div class="bg-rose-50/50 rounded-xl p-3 border border-rose-100"><div class="text-[11px] text-rose-600 font-bold uppercase mb-1">Gagal / Batal</div><div class="font-black text-lg text-rose-700">' + formatNum(d.failed) + '</div></div>'
        + '<div class="bg-blue-50/50 rounded-xl p-3 border border-blue-100"><div class="text-[11px] text-blue-600 font-bold uppercase mb-1">Sedang Proses</div><div class="font-black text-lg text-blue-700">' + formatNum(d.processing) + '</div></div>'
        + '</div>';

    if (d.recent_completed.length > 0) {
        html += '<h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Pesanan Terakhir Selesai</h4>'
            + '<div class="space-y-2">';
        d.recent_completed.forEach(function (o) {
            html += '<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-sm bg-gray-50 rounded-lg p-3 border border-gray-100">'
                + '<div><span class="font-medium text-gray-800">' + formatNum(o.quantity) + ' Jumlah</span> <span class="text-gray-400 mx-1">•</span> <span class="text-gray-500">Dalam ' + fmtDur(o.duration) + '</span></div>'
                + '<div class="text-xs font-medium text-gray-400">' + fmtDate(o.created_at) + '</div>'
                + '</div>';
        });
        html += '</div>';
    }
    
    html += '</div></div>';
    box.innerHTML = html;
}

function formatIDR(n) {
    return '<?= e((string) setting('currency', 'IDR')) ?> ' + new Intl.NumberFormat('id-ID', {maximumFractionDigits:2}).format(n);
}

function formatNum(n) {
    return new Intl.NumberFormat('id-ID', {maximumFractionDigits:0}).format(n);
}

qty.addEventListener('input', recalc);
comments.addEventListener('input', recalc);
serviceTS.on('change', recalc);

if (PRESELECTED_ID && SERVICES_BY_ID[String(PRESELECTED_ID)]) {
    const svc = SERVICES_BY_ID[String(PRESELECTED_ID)];
    categoryTS.setValue(String(svc.category_id), true);
    fillServiceOptions(SERVICES.filter(function (s) { return s.category_id === svc.category_id; }));
    setServicePlaceholder('Pilih layanan...');
    serviceTS.setValue(String(svc.id), true);
}
recalc();
</script>

<?php
user_footer();