<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$stmt = $pdo->prepare("SELECT api_key FROM api_keys WHERE user_id = :uid AND status = 'active' ORDER BY id DESC LIMIT 1");
$stmt->execute([':uid' => $user['id']]);
$apiKey = (string) $stmt->fetchColumn();

$base = rtrim((string) setting('app_url', ''), '/');

$actions = [
    [
        'action' => 'balance', 'method' => 'POST', 'desc' => 'Cek saldo akun',
        'params' => [],
        'req' => "key={API_KEY}&action=balance",
        'res' => "{\n  \"balance\": \"100.84292\",\n  \"currency\": \"IDR\"\n}",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Invalid or missing API key\"\n}",
    ],
    [
        'action' => 'services', 'method' => 'POST', 'desc' => 'Daftar layanan aktif',
        'params' => [['type', 'opsional, filter tipe layanan']],
        'req' => "key={API_KEY}&action=services",
        'res' => "[\n  {\n    \"service\": 1,\n    \"name\": \"Followers\",\n    \"type\": \"Default\",\n    \"category\": \"First Category\",\n    \"rate\": \"0.90000\",\n    \"min\": \"50\",\n    \"max\": \"10000\",\n    \"refill\": true,\n    \"cancel\": true\n  }\n]",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Invalid or missing API key\"\n}",
    ],
    [
        'action' => 'add', 'method' => 'POST', 'desc' => 'Buat order baru',
        'is_multi' => true,
        'types' => [
            'default' => [
                'name' => 'Default',
                'params' => [
                    ['service', 'wajib, ID layanan'],
                    ['link', 'wajib, link ke halaman target'],
                    ['quantity', 'wajib, jumlah yang dibutuhkan'],
                    ['runs', 'opsional, jumlah pengulangan (drip-feed)'],
                    ['interval', 'opsional, jeda waktu dalam menit (drip-feed)'],
                ],
                'req' => "key={API_KEY}&action=add&service=1&link=https://t.me/post&quantity=100",
            ],
            'package' => [
                'name' => 'Package',
                'params' => [
                    ['service', 'wajib, ID layanan'],
                    ['link', 'wajib, link ke halaman target'],
                ],
                'req' => "key={API_KEY}&action=add&service=1&link=https://t.me/post",
            ],
            'custom_comments' => [
                'name' => 'Custom Comments',
                'params' => [
                    ['service', 'wajib, ID layanan'],
                    ['link', 'wajib, link ke halaman target'],
                    ['comments', 'wajib, daftar komentar dipisah baris baru (\r\n atau \n)'],
                ],
                'req' => "key={API_KEY}&action=add&service=1&link=https://t.me/post&comments=Komentar%20pertama%0AKomentar%20kedua",
            ],
            'comment_likes' => [
                'name' => 'Comment Likes',
                'params' => [
                    ['service', 'wajib, ID layanan'],
                    ['link', 'wajib, link ke halaman / komentar target'],
                    ['quantity', 'wajib, jumlah yang dibutuhkan'],
                    ['username', 'wajib, username dari pemilik komentar'],
                ],
                'req' => "key={API_KEY}&action=add&service=1&link=https://t.me/post&quantity=100&username=johndoe",
            ],
        ],
        'res' => "{\n  \"order\": 23501\n}",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Parameter service wajib diisi.\"\n}",
    ],
    [
        'action' => 'status', 'method' => 'POST', 'desc' => 'Cek status order',
        'params' => [['order', 'ID order (single)'], ['orders', 'ID order pisah koma (multiple, maks 100)']],
        'req' => "key={API_KEY}&action=status&order=23501",
        'res' => "{\n  \"charge\": \"0.27819\",\n  \"start_count\": \"3572\",\n  \"status\": \"Partial\",\n  \"remains\": \"157\",\n  \"currency\": \"IDR\"\n}",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Order tidak ditemukan.\"\n}",
    ],
    [
        'action' => 'refill', 'method' => 'POST', 'desc' => 'Ajukan refill',
        'params' => [['order', 'ID order (single)'], ['orders', 'ID order pisah koma (multiple, maks 100)']],
        'req' => "key={API_KEY}&action=refill&order=23501",
        'res' => "{\n  \"refill\": \"1\"\n}",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Parameter order wajib diisi.\"\n}",
    ],
    [
        'action' => 'refill_status', 'method' => 'POST', 'desc' => 'Cek status refill',
        'params' => [['refill', 'ID refill (single)'], ['refills', 'ID refill pisah koma (multiple, maks 100)']],
        'req' => "key={API_KEY}&action=refill_status&refill=1",
        'res' => "{\n  \"status\": \"Completed\"\n}",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Refill not found\"\n}",
    ],
    [
        'action' => 'cancel', 'method' => 'POST', 'desc' => 'Batalkan order',
        'params' => [['orders', 'wajib, ID order pisah koma (maks 100)']],
        'req' => "key={API_KEY}&action=cancel&orders=9,2",
        'res' => "[\n  {\n    \"order\": \"9\",\n    \"cancel\": {\n      \"error\": \"Incorrect order ID\"\n    }\n  },\n  {\n    \"order\": \"2\",\n    \"cancel\": \"2\"\n  }\n]",
        'err' => "{\n  \"error\": true,\n  \"message\": \"Parameter orders wajib diisi.\"\n}",
    ],
];

$statusMap = [
    'pending' => 'Pending', 'processing' => 'Processing', 'in_progress' => 'In progress',
    'partial' => 'Partial', 'completed' => 'Completed', 'canceled' => 'Canceled',
];

user_header('Dokumentasi API');
?>

<!-- Header -->
<div class="mb-8">
    <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight mb-2">Dokumentasi API</h1>
    <p class="text-gray-500 text-sm max-w-2xl leading-relaxed">
        Integrasikan layanan kami ke dalam sistem Anda. API ini mengikuti format standar SMM Panel (<code class="bg-gray-100 px-1.5 py-0.5 rounded text-gray-700 font-mono text-xs">key + action</code>). Semua balasan (response) angka dikembalikan sebagai string.
    </p>
</div>

<!-- API Key Section -->
<?php if ($apiKey === ''): ?>
<div class="mb-8 p-5 rounded-xl border border-amber-200 bg-amber-50 flex items-start gap-4">
    <div class="p-2 bg-amber-100 rounded-lg text-amber-600 mt-0.5">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
    </div>
    <div>
        <h3 class="text-amber-800 font-bold mb-1">API Key Belum Tersedia</h3>
        <p class="text-amber-700 text-sm mb-3">Anda belum memiliki API key yang aktif. Silakan buat terlebih dahulu untuk mulai menggunakan layanan API.</p>
        <a href="/user/api-keys.php" class="inline-flex items-center px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg transition-colors">
            Buat API Key
        </a>
    </div>
</div>
<?php else: ?>
<div class="mb-8 bg-white rounded-2xl shadow-sm border border-gray-200 p-5 md:p-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="text-sm font-bold text-gray-800 mb-1">Kredensial API Anda</div>
            <div class="text-xs text-gray-500">Gunakan key ini untuk mengautentikasi setiap permintaan API Anda. <span class="text-red-500 font-medium">Jaga kerahasiaannya!</span></div>
        </div>
        <div class="flex gap-2 items-center w-full md:w-auto">
            <div class="relative w-full md:w-72">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path></svg>
                </div>
                <input type="text" readonly value="<?= e($apiKey) ?>" class="w-full pl-9 pr-3 py-2.5 border border-gray-200 rounded-xl bg-gray-50 text-gray-600 font-mono text-xs focus:outline-none">
            </div>
            <button onclick="navigator.clipboard.writeText(this.previousElementSibling.querySelector('input').value).then(()=> { this.innerHTML='<svg class=\'w-4 h-4 mr-1.5\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M5 13l4 4L19 7\'></path></svg>Tersalin'; this.classList.add('bg-green-600'); this.classList.remove('bg-primary'); setTimeout(()=>{ this.innerHTML='Salin'; this.classList.remove('bg-green-600'); this.classList.add('bg-primary'); }, 2000) })"
                    class="inline-flex items-center px-4 py-2.5 rounded-xl text-white text-sm font-bold transition-colors bg-primary hover:opacity-90" style="background:var(--primary)">
                Salin
            </button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Overview Cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-8">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 flex flex-col">
        <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center mb-4">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
        </div>
        <h2 class="font-bold text-gray-800 mb-2">Endpoint URL</h2>
        <div class="mt-auto">
            <div class="font-mono text-xs bg-gray-50 border border-gray-200 text-gray-600 rounded-lg p-2.5 break-all"><?= e($base) ?>/api/v2</div>
            <p class="text-[11px] text-gray-500 mt-2 leading-tight">Mendukung request POST atau GET (direkomendasikan POST).</p>
        </div>
    </div>
    
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 flex flex-col">
        <div class="w-10 h-10 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center mb-4">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
        </div>
        <h2 class="font-bold text-gray-800 mb-2">Autentikasi</h2>
        <div class="mt-auto space-y-2">
            <p class="text-[11px] text-gray-500 leading-tight">Via Parameter body/query <code>key</code>, atau via Header:</p>
            <div class="font-mono text-[11px] text-gray-600 bg-gray-50 border border-gray-200 rounded-lg p-2">Authorization: Bearer {API_KEY}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 flex flex-col">
        <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center mb-4">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path></svg>
        </div>
        <h2 class="font-bold text-gray-800 mb-2">Format Data</h2>
        <div class="mt-auto">
            <p class="text-[11px] text-gray-500 leading-tight mb-2">Kirim request dengan Content-Type: <code class="bg-gray-100 px-1 py-0.5 rounded text-gray-700">application/x-www-form-urlencoded</code></p>
            <p class="text-[11px] text-gray-500 leading-tight">Response API selalu berformat <span class="font-bold text-gray-700">JSON</span> murni.</p>
        </div>
    </div>
</div>

<!-- HTTP & Order Status Sections -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- HTTP Errors -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/50 flex items-center gap-2">
            <div class="w-2 h-2 rounded-full bg-red-500"></div>
            <span class="font-bold text-gray-800 text-sm">Kode Error HTTP</span>
        </div>
        <div class="p-5 grid grid-cols-1 gap-4">
            <div class="flex items-start gap-4">
                <span class="px-2 py-1 bg-red-50 text-red-600 font-mono text-xs font-bold rounded border border-red-100">401</span>
                <div>
                    <div class="text-sm font-semibold text-gray-800">Key Invalid / Kosong</div>
                    <div class="text-xs text-gray-500 font-mono mt-1 break-all">{"error": true, "message": "Invalid or missing API key"}</div>
                </div>
            </div>
            <div class="flex items-start gap-4">
                <span class="px-2 py-1 bg-amber-50 text-amber-600 font-mono text-xs font-bold rounded border border-amber-100">400</span>
                <div>
                    <div class="text-sm font-semibold text-gray-800">Bad Request (Parameter Kurang)</div>
                    <div class="text-xs text-gray-500 font-mono mt-1 break-all">{"error": true, "message": "Parameter service wajib diisi."}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Status Map -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/50 flex items-center gap-2">
            <div class="w-2 h-2 rounded-full bg-blue-500"></div>
            <span class="font-bold text-gray-800 text-sm">Pemetaan Status Order</span>
        </div>
        <div class="p-5 flex-1 bg-gray-50/30">
            <div class="flex flex-wrap gap-2.5">
                <?php 
                $colors = [
                    'pending' => 'bg-gray-100 text-gray-600 border-gray-200', 
                    'processing' => 'bg-blue-50 text-blue-600 border-blue-200', 
                    'in_progress' => 'bg-indigo-50 text-indigo-600 border-indigo-200',
                    'partial' => 'bg-amber-50 text-amber-600 border-amber-200', 
                    'completed' => 'bg-emerald-50 text-emerald-600 border-emerald-200', 
                    'canceled' => 'bg-rose-50 text-rose-600 border-rose-200'
                ];
                foreach ($statusMap as $k => $v): 
                    $colorClass = $colors[$k] ?? 'bg-gray-100 text-gray-700 border-gray-200';
                ?>
                    <div class="flex items-center text-xs font-medium bg-white border rounded-lg overflow-hidden shadow-sm">
                        <span class="px-2.5 py-1.5 border-r border-gray-100 text-gray-500"><?= e($k) ?></span>
                        <span class="px-2.5 py-1.5 font-bold <?= $colorClass ?>"><?= e($v) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- API Endpoints List -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden mb-6">
    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
        <h2 class="font-bold text-gray-800 text-lg">Referensi Endpoint</h2>
        <button id="expandAll" class="text-xs font-semibold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-lg transition-colors">
            Buka Semua
        </button>
    </div>
    
    <div class="divide-y divide-gray-100">
        <?php foreach ($actions as $i => $ep): ?>
        <div class="api-card group transition-colors hover:bg-gray-50/30">
            <!-- Header Row (Clickable) -->
            <button type="button" data-expand class="w-full text-left flex flex-wrap sm:flex-nowrap items-center gap-4 px-6 py-4 cursor-pointer focus:outline-none">
                <span class="px-2.5 py-1 rounded-md text-[10px] font-bold bg-green-100 text-green-700 uppercase tracking-wider shrink-0">
                    <?= e($ep['method']) ?>
                </span>
                <span class="font-mono text-sm shrink-0">
                    action=<span class="font-bold text-blue-600"><?= e($ep['action']) ?></span>
                </span>
                <span class="text-sm text-gray-500 flex-1 min-w-[200px] truncate group-hover:text-gray-700 transition-colors">
                    <?= e($ep['desc']) ?>
                </span>
                <span class="shrink-0 text-gray-400 group-hover:text-blue-600 transition-colors ml-auto">
                    <!-- SVG Chevron -->
                    <svg class="w-5 h-5 transform transition-transform duration-200 chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                </span>
            </button>
            
            <!-- Body Content -->
            <div data-body class="hidden px-6 pb-6 pt-2">
                <div class="border-t border-gray-100 pt-4 grid gap-6">
                    
                    <?php if (isset($ep['is_multi']) && $ep['is_multi']): ?>
                        <!-- TABS FOR MULTI-TYPE (ADD ACTION) -->
                        <div>
                            <div class="flex flex-wrap gap-2 mb-5">
                                <?php $isFirst = true; foreach ($ep['types'] as $key => $type): ?>
                                    <button type="button" data-tab-btn="<?= $key ?>" class="tab-btn px-4 py-2 text-xs font-bold rounded-lg transition-all <?= $isFirst ? 'bg-blue-100 text-blue-700 ring-2 ring-blue-500' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
                                        <?= e($type['name']) ?>
                                    </button>
                                <?php $isFirst = false; endforeach; ?>
                            </div>

                            <?php $isFirst = true; foreach ($ep['types'] as $key => $type): ?>
                                <div data-tab-content="<?= $key ?>" class="tab-content <?= $isFirst ? '' : 'hidden' ?>">
                                    <!-- Table Parameters -->
                                    <div class="mb-6">
                                        <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Parameter Request (<?= e($type['name']) ?>)</div>
                                        <div class="overflow-hidden rounded-xl border border-gray-200">
                                            <table class="w-full text-sm text-left">
                                                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                                                    <tr>
                                                        <th class="px-4 py-2.5 font-semibold">Parameter</th>
                                                        <th class="px-4 py-2.5 font-semibold">Keterangan</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100 bg-white">
                                                    <?php foreach ($type['params'] as $p): ?>
                                                    <tr class="hover:bg-gray-50/50">
                                                        <td class="px-4 py-2.5 font-mono text-xs text-slate-700 bg-gray-50/30 w-1/3">
                                                            <?= e($p[0]) ?>
                                                            <?php if (str_contains($p[1], 'wajib')): ?>
                                                                <span class="ml-1 text-red-500">*</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="px-4 py-2.5 text-gray-600 text-xs leading-relaxed">
                                                            <?= preg_replace('/(wajib|opsional)/i', '<b>$1</b>', e($p[1])) ?>
                                                        </td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- Request Example -->
                                    <div class="rounded-xl bg-slate-900 border border-slate-700 overflow-hidden shadow-sm">
                                        <div class="px-4 py-2 bg-slate-800 border-b border-slate-700 flex items-center justify-between">
                                            <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider">Example Request (<?= e($type['name']) ?>)</span>
                                        </div>
                                        <div class="p-4 overflow-x-auto">
                                            <code class="font-mono text-xs text-sky-300 whitespace-pre-wrap break-all leading-relaxed">curl -X POST -d "<?= e(str_replace('{API_KEY}', $apiKey !== '' ? $apiKey : 'YOUR_API_KEY', $type['req'])) ?>" <?= e($base) ?>/api/v2</code>
                                        </div>
                                    </div>
                                </div>
                            <?php $isFirst = false; endforeach; ?>
                        </div>
                        
                    <?php else: ?>
                        <!-- STANDARD SINGLE PARAMETER TABLE -->
                        <?php if (isset($ep['params']) && $ep['params'] !== []): ?>
                        <div>
                            <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Parameter Request</div>
                            <div class="overflow-hidden rounded-xl border border-gray-200">
                                <table class="w-full text-sm text-left">
                                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                                        <tr>
                                            <th class="px-4 py-2.5 font-semibold">Parameter</th>
                                            <th class="px-4 py-2.5 font-semibold">Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 bg-white">
                                        <?php foreach ($ep['params'] as $p): ?>
                                        <tr class="hover:bg-gray-50/50">
                                            <td class="px-4 py-2.5 font-mono text-xs text-slate-700 bg-gray-50/30 w-1/3">
                                                <?= e($p[0]) ?>
                                                <?php if (str_contains($p[1], 'wajib')): ?>
                                                    <span class="ml-1 text-red-500">*</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-2.5 text-gray-600 text-xs leading-relaxed">
                                                <?= preg_replace('/(wajib|opsional)/i', '<b>$1</b>', e($p[1])) ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Standard Single Request Example -->
                        <div class="rounded-xl bg-slate-900 border border-slate-700 overflow-hidden shadow-sm">
                            <div class="px-4 py-2 bg-slate-800 border-b border-slate-700 flex items-center justify-between">
                                <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider">Example Request (cURL)</span>
                            </div>
                            <div class="p-4 overflow-x-auto">
                                <code class="font-mono text-xs text-sky-300 whitespace-pre-wrap break-all leading-relaxed">curl -X POST -d "<?= e(str_replace('{API_KEY}', $apiKey !== '' ? $apiKey : 'YOUR_API_KEY', $ep['req'])) ?>" <?= e($base) ?>/api/v2</code>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Common Responses (Applied for both Single and Multi types) -->
                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                        <!-- Response Success Block -->
                        <div class="rounded-xl bg-slate-900 border border-slate-700 overflow-hidden shadow-sm">
                            <div class="px-4 py-2 bg-slate-800 border-b border-slate-700 flex items-center">
                                <div class="w-2 h-2 rounded-full bg-emerald-500 mr-2"></div>
                                <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider">Response Sukses</span>
                            </div>
                            <div class="p-4 overflow-x-auto">
                                <code class="font-mono text-xs text-emerald-300 whitespace-pre leading-relaxed"><?= e($ep['res']) ?></code>
                            </div>
                        </div>

                        <!-- Response Error Block -->
                        <div class="rounded-xl bg-slate-900 border border-slate-700 overflow-hidden shadow-sm">
                            <div class="px-4 py-2 bg-slate-800 border-b border-slate-700 flex items-center">
                                <div class="w-2 h-2 rounded-full bg-rose-500 mr-2"></div>
                                <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider">Response Error</span>
                            </div>
                            <div class="p-4 overflow-x-auto">
                                <code class="font-mono text-xs text-rose-300 whitespace-pre leading-relaxed"><?= e($ep['err']) ?></code>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Script Interaktif untuk Akordeon & Tabs -->
<script>
// Expand/Collapse Accordion
document.querySelectorAll('[data-expand]').forEach(btn => {
    btn.addEventListener('click', () => {
        const body = btn.nextElementSibling;
        const chevron = btn.querySelector('.chevron');
        
        body.classList.toggle('hidden');
        if (!body.classList.contains('hidden')) {
            chevron.classList.add('rotate-180');
            btn.classList.add('bg-gray-50/50');
        } else {
            chevron.classList.remove('rotate-180');
            btn.classList.remove('bg-gray-50/50');
        }
    });
});

// Expand All / Collapse All
document.getElementById('expandAll').addEventListener('click', function () {
    const isOpening = this.textContent.trim() === 'Buka Semua';
    
    document.querySelectorAll('.api-card').forEach(card => {
        const body = card.querySelector('[data-body]');
        const btn = card.querySelector('[data-expand]');
        const chevron = btn.querySelector('.chevron');
        
        if (isOpening) {
            body.classList.remove('hidden');
            chevron.classList.add('rotate-180');
            btn.classList.add('bg-gray-50/50');
        } else {
            body.classList.add('hidden');
            chevron.classList.remove('rotate-180');
            btn.classList.remove('bg-gray-50/50');
        }
    });
    
    this.textContent = isOpening ? 'Tutup Semua' : 'Buka Semua';
    
    if (isOpening) {
        this.classList.replace('bg-blue-50', 'bg-red-50');
        this.classList.replace('text-blue-600', 'text-red-600');
    } else {
        this.classList.replace('bg-red-50', 'bg-blue-50');
        this.classList.replace('text-red-600', 'text-blue-600');
    }
});

// Tabs System untuk Action Add
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const targetId = this.getAttribute('data-tab-btn');
        const container = this.closest('[data-body]'); // Dapatkan parent kontainer
        
        // Reset semua tombol di dalam kontainer ini
        container.querySelectorAll('.tab-btn').forEach(b => {
            b.className = 'tab-btn px-4 py-2 text-xs font-bold rounded-lg transition-all bg-gray-100 text-gray-600 hover:bg-gray-200';
        });
        
        // Aktifkan tombol yang diklik
        this.className = 'tab-btn px-4 py-2 text-xs font-bold rounded-lg transition-all bg-blue-100 text-blue-700 ring-2 ring-blue-500';
        
        // Sembunyikan semua konten di dalam kontainer ini
        container.querySelectorAll('.tab-content').forEach(content => {
            content.classList.add('hidden');
        });
        
        // Tampilkan konten yang sesuai
        container.querySelector(`[data-tab-content="${targetId}"]`).classList.remove('hidden');
    });
});
</script>

<?php
user_footer();