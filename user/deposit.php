<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/DepositService.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$error = null;
$returnInfo = null;

if (isset($_GET['status']) && $_GET['status'] === 'return') {
    $returnInfo = 'Pembayaran diproses. Saldo otomatis masuk setelah callback dari gateway (tunggu beberapa saat).';
}

// Metode pembayaran aktif
$methods = $pdo->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY sort ASC, id ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cancel') {
        $depositId = (int) ($_POST['deposit_id'] ?? 0);
        try {
            (new DepositService())->cancel($depositId, (int) $user['id']);
            logUser((int) $user['id'], 'deposit cancel #' . $depositId);
            flash('success', 'Deposit berhasil dibatalkan.');
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        redirect('/user/deposit.php?view=' . $depositId);
    }

    // Hilangkan titik ribuan dari input jika ada (karena UI baru pakai format Rupiah)
    $rawAmount = (string) ($_POST['amount'] ?? '0');
    $amount = (float) str_replace('.', '', $rawAmount);
    $methodId = (int) ($_POST['method_id'] ?? 0);

    $methodStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE id = :id AND is_active = 1');
    $methodStmt->execute([':id' => $methodId]);
    $method = $methodStmt->fetch();

    if ($method === false) {
        $error = 'Metode pembayaran tidak valid.';
    } elseif ((float) ($method['min_amount'] ?? 0) > 0 && $amount < (float) $method['min_amount']) {
        $error = 'Minimal deposit untuk metode ini: ' . money((float) $method['min_amount']);
    } else {
        try {
            $deposit = (new DepositService())->create(
                (int) $user['id'],
                $amount + (float) $method['fee'],
                (string) $method['gateway'],
                (string) $method['code'],
                (string) ($method['type'] ?? 'auto'),
                (string) ($method['account_info'] ?? '')
            );
            logUser((int) $user['id'], 'deposit create #' . $deposit['id']);
            flash('success', 'Instruksi pembayaran berhasil dibuat.');
            redirect('/user/deposit.php?view=' . $deposit['id']);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

function depositStatusTheme(string $status): array
{
    $themes = [
        'success' => ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-700', 'border' => 'border-emerald-200', 'icon' => 'text-emerald-500'],
        'pending' => ['bg' => 'bg-amber-50', 'text' => 'text-amber-700', 'border' => 'border-amber-200', 'icon' => 'text-amber-500'],
        'failed' => ['bg' => 'bg-rose-50', 'text' => 'text-rose-700', 'border' => 'border-rose-200', 'icon' => 'text-rose-500'],
        'expired' => ['bg' => 'bg-gray-50', 'text' => 'text-gray-600', 'border' => 'border-gray-200', 'icon' => 'text-gray-400'],
    ];
    return $themes[strtolower($status)] ?? ['bg' => 'bg-gray-50', 'text' => 'text-gray-500', 'border' => 'border-gray-200', 'icon' => 'text-gray-400'];
}

user_header('Deposit Saldo');
?>

<!-- ============================================== -->
<!-- DETAIL / INVOICE DEPOSIT                       -->
<!-- ============================================== -->
<?php if (isset($_GET['view'])): ?>
<?php
    $stmt = $pdo->prepare('SELECT * FROM deposits WHERE id = :id AND user_id = :uid');
    $stmt->execute([':id' => (int) $_GET['view'], ':uid' => $user['id']]);
    $dep = $stmt->fetch();
    
    if ($dep !== false):
        $mStmt = $pdo->prepare('SELECT name FROM payment_methods WHERE code = :code LIMIT 1');
        $mStmt->execute([':code' => (string) $dep['gateway']]);
        $methodName = $mStmt->fetchColumn() ?: ucfirst((string) $dep['gateway']);
        $raw = json_decode((string) $dep['raw_response'], true);
        $theme = depositStatusTheme((string) $dep['status']);
?>
    <div class="max-w-2xl mx-auto mb-10">
        <!-- Navigasi Kembali -->
        <a href="/user/deposits.php" class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-gray-900 transition-colors group mb-6">
            <svg class="w-4 h-4 transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            Kembali ke Riwayat Deposit
        </a>

        <?php if ($returnInfo): ?>
            <div class="mb-6 p-4 rounded-xl border border-blue-200 bg-blue-50 text-blue-700 text-sm font-medium flex items-start gap-3">
                <svg class="w-5 h-5 text-blue-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <?= e($returnInfo) ?>
            </div>
        <?php endif; ?>
        <?php $flashMsg = flashGet('success'); if ($flashMsg): ?>
            <div class="mb-6 p-4 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 text-sm font-medium flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <?= e(is_array($flashMsg) ? implode(' ', $flashMsg) : $flashMsg) ?>
            </div>
        <?php endif; ?>

        <!-- Invoice Card -->
        <div class="bg-white rounded-[2rem] shadow-sm border border-gray-100 overflow-hidden relative">
            
            <!-- Ornamen Invoice Header -->
            <div class="h-4 w-full bg-gray-50/50 flex border-b border-gray-100 opacity-50">
                <?php for($i=0; $i<20; $i++): ?>
                    <div class="flex-1 border-r border-dashed border-gray-300"></div>
                <?php endfor; ?>
            </div>

            <div class="p-6 md:p-10">
                <!-- Header / Status -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8 pb-8 border-b border-gray-100">
                    <div>
                        <div class="text-[11px] font-bold text-gray-400 uppercase tracking-widest mb-1">Faktur Deposit</div>
                        <h1 class="text-3xl font-extrabold text-gray-900 font-mono tracking-tight">INV-#<?= (int) $dep['id'] ?></h1>
                    </div>
                    <div class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold border uppercase tracking-wide <?= $theme['bg'] ?> <?= $theme['text'] ?> <?= $theme['border'] ?>">
                        <div class="w-2 h-2 rounded-full <?= str_replace('text', 'bg', $theme['icon']) ?>"></div>
                        <?= e($dep['status']) ?>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <!-- Metode Pembayaran -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Metode Pembayaran</div>
                        <div class="text-lg font-bold text-gray-800"><?= e($methodName) ?></div>
                        <div class="text-sm font-medium text-gray-500 mt-1">Ref: <?= e($dep['unique_code']) ?></div>
                    </div>
                    
                    <!-- Waktu -->
                    <div class="md:text-right">
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Waktu Permintaan</div>
                        <div class="text-base font-bold text-gray-800"><?= e(date('d F Y, H:i', strtotime($dep['created_at']))) ?></div>
                        <?php if (strtolower((string) $dep['status']) === 'pending' && $dep['expired_at']): ?>
                            <div class="text-sm font-medium text-red-500 mt-1">Batas Bayar: <?= e(date('H:i, d M Y', strtotime($dep['expired_at']))) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Detail Pembayaran / Virtual Account -->
                <?php if ($dep['va_number'] || $dep['payment_code'] || $dep['qr_content'] || (is_array($raw) && ($raw['type'] ?? '') === 'manual' && !empty($raw['account_info']))): ?>
                <div class="mb-8 p-6 bg-blue-50/50 border border-blue-100 rounded-2xl">
                    <h3 class="text-sm font-bold text-blue-800 mb-4 flex items-center gap-2">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Instruksi Pembayaran
                    </h3>
                    
                    <div class="space-y-4">
                        <?php if ($dep['va_number']): ?>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 rounded-xl border border-gray-100 shadow-sm">
                                <div class="text-xs text-gray-500 font-bold uppercase tracking-wider">Virtual Account (VA)</div>
                                <div class="flex items-center gap-3">
                                    <div class="text-lg md:text-xl font-mono font-black text-gray-900 tracking-wider copy-target"><?= e($dep['va_number']) ?></div>
                                    <button onclick="copyToClipboard(this)" class="p-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg transition-colors" title="Salin">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($dep['payment_code']): ?>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 rounded-xl border border-gray-100 shadow-sm">
                                <div class="text-xs text-gray-500 font-bold uppercase tracking-wider">Kode Pembayaran</div>
                                <div class="flex items-center gap-3">
                                    <div class="text-lg md:text-xl font-mono font-black text-gray-900 tracking-wider copy-target"><?= e($dep['payment_code']) ?></div>
                                    <button onclick="copyToClipboard(this)" class="p-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg transition-colors" title="Salin">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (is_array($raw) && ($raw['type'] ?? '') === 'manual' && !empty($raw['account_info'])): ?>
                            <div class="bg-white p-4 rounded-xl border border-gray-100 shadow-sm">
                                <div class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-2">Transfer Ke Rekening Berikut:</div>
                                <div class="font-mono text-sm text-gray-800 whitespace-pre-wrap font-medium leading-relaxed"><?= e(implode("\n", preg_split('/\R/', (string) $raw['account_info']) ?: [])) ?></div>
                                <div class="mt-3 text-[11px] text-amber-600 bg-amber-50 p-2 rounded">Perhatian: Transfer wajib sama persis dengan nominal (hingga 3 digit terakhir) agar dikonfirmasi otomatis.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Rincian Biaya -->
                <h3 class="text-sm font-bold text-gray-800 mb-4 border-b border-gray-100 pb-2">Rincian Saldo</h3>
                <div class="bg-gray-50/50 rounded-2xl p-5 border border-gray-100 space-y-4 mb-8">
                    
                    <div class="flex justify-between items-center text-sm font-medium text-gray-600">
                        <span>Nominal Deposit</span>
                        <span><?= e(money($dep['amount'])) ?></span>
                    </div>
                    
                    <?php if ((float) ($dep['fee'] ?? 0) > 0): ?>
                    <div class="flex justify-between items-center text-sm font-medium text-red-500">
                        <span>Biaya Admin (Fee)</span>
                        <span>- <?= e(money((float) $dep['fee'])) ?></span>
                    </div>
                    <?php endif; ?>

                    <div class="pt-4 border-t border-gray-200 border-dashed flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <span class="text-base font-bold text-gray-800">Total Yang Harus Dibayar</span>
                        <div class="flex items-center gap-2">
                            <span class="text-2xl md:text-3xl font-black text-gray-900 copy-target"><?= e(money((float)$dep['amount'] + (float)$dep['fee'])) ?></span>
                            <?php if (strtolower((string) $dep['status']) === 'pending'): ?>
                                <button onclick="copyToClipboard(this)" class="p-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg transition-colors" title="Salin Nominal">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ((float) ($dep['net_amount'] ?? 0) > 0): ?>
                    <div class="mt-4 pt-4 border-t border-gray-200 flex justify-between items-center bg-emerald-50 p-3 rounded-xl border border-emerald-100">
                        <span class="text-sm font-bold text-emerald-800">Saldo Masuk (Net)</span>
                        <span class="text-lg font-black text-emerald-600">+ <?= e(money((float) $dep['net_amount'])) ?></span>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
            
            <!-- Actions Footer -->
            <div class="bg-gray-50 p-6 border-t border-gray-100 flex flex-col sm:flex-row items-center gap-3 justify-end">
                <?php if (strtolower((string) $dep['status']) === 'pending'): ?>
                    <form method="post" class="w-full sm:w-auto order-2 sm:order-1" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan deposit ini? Tindakan tidak dapat diurungkan.')">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="deposit_id" value="<?= (int) $dep['id'] ?>">
                        <button class="w-full sm:w-auto px-6 py-3 rounded-xl border-2 border-red-100 text-red-600 hover:bg-red-50 text-sm font-bold transition-colors focus:outline-none focus:ring-4 focus:ring-red-100">
                            Batalkan Deposit
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($dep['checkout_url']): ?>
                    <a href="<?= e($dep['checkout_url']) ?>" target="_blank" class="w-full sm:w-auto px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg shadow-blue-500/30 hover:-translate-y-0.5 active:translate-y-0 transition-all flex items-center justify-center gap-2 order-1 sm:order-2" style="background:var(--primary)">
                        Bayar Sekarang
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    function copyToClipboard(button) {
        const targetElement = button.parentElement.querySelector('.copy-target');
        if (!targetElement) return;
        
        // Bersihkan teks dari Rp dan titik
        let textToCopy = targetElement.innerText.trim();
        textToCopy = textToCopy.replace(/[^0-9]/g, ''); // Hapus semua kecuali angka
        
        // Jika aslinya bukan uang (VA atau kode), kembalikan ke teks asli
        if(!targetElement.innerText.includes('Rp') && !targetElement.innerText.includes('IDR')) {
            textToCopy = targetElement.innerText.trim();
        }

        navigator.clipboard.writeText(textToCopy).then(() => {
            const originalIcon = button.innerHTML;
            button.innerHTML = '<svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>';
            button.classList.add('bg-emerald-100');
            setTimeout(() => {
                button.innerHTML = originalIcon;
                button.classList.remove('bg-emerald-100');
            }, 2000);
        });
    }
    </script>

<?php else: ?>
    <div class="min-h-[50vh] flex flex-col items-center justify-center text-center px-4">
        <div class="w-16 h-16 bg-gray-100 text-gray-400 rounded-full flex items-center justify-center mb-4">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <h2 class="text-xl font-bold text-gray-800 mb-2">Deposit Tidak Ditemukan</h2>
        <p class="text-sm text-gray-500 mb-6">Faktur yang Anda cari mungkin telah dihapus atau tidak valid.</p>
        <a href="/user/deposits.php" class="px-6 py-2.5 bg-gray-900 text-white font-bold text-sm rounded-xl hover:bg-gray-800 transition-colors">Lihat Riwayat</a>
    </div>
<?php endif; ?>

<!-- ============================================== -->
<!-- FORM BUAT DEPOSIT BARU                         -->
<!-- ============================================== -->
<?php else: ?>

<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 md:mb-8">
    <div>
        <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900 tracking-tight">Isi Saldo</h1>
        <p class="text-sm text-gray-500 mt-1">Pilih metode pembayaran dan lakukan deposit dengan aman.</p>
    </div>
    <a href="/user/deposits.php" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold text-gray-700 bg-white border border-gray-200 transition-all hover:bg-gray-50 hover:shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        Riwayat Deposit
    </a>
</div>

<?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium flex items-start gap-3">
        <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <?= e($error) ?>
    </div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3 items-start">
    
    <!-- Area Kiri: Form & Metode -->
    <div class="lg:col-span-2 space-y-6">
        <form method="post" id="depositForm" class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 md:p-8">
            <?= Csrf::field() ?>
            
            <!-- Step 1: Nominal -->
            <div class="mb-8">
                <div class="flex items-center gap-2 mb-4 border-b border-gray-100 pb-2">
                    <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center">1</div>
                    <h2 class="text-base font-bold text-gray-800">Nominal Deposit</h2>
                </div>
                
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 font-bold tracking-widest text-lg">Rp</span>
                    <input type="text" name="amount" id="amountInput" required
                           class="w-full pl-14 pr-4 py-4 border border-gray-300 rounded-xl text-xl font-black text-gray-900 focus:ring-2 outline-none transition-shadow" 
                           style="--tw-ring-color: var(--primary);" placeholder="0">
                </div>
                
                <!-- Quick Amount Chips -->
                <div class="flex flex-wrap gap-2 mt-4">
                    <?php foreach ([10000, 50000, 100000, 250000, 500000, 1000000] as $chip): ?>
                        <button type="button" class="chip-amount flex-1 min-w-[30%] sm:min-w-0 sm:flex-none text-xs font-bold px-3 py-2 rounded-lg border border-gray-200 text-gray-600 hover:border-blue-500 hover:text-blue-600 hover:bg-blue-50 transition-colors" data-amount="<?= (int) $chip ?>">
                            <?= e(number_format($chip, 0, ',', '.')) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 2: Metode Pembayaran -->
            <div class="mb-4">
                <div class="flex items-center gap-2 mb-4 border-b border-gray-100 pb-2">
                    <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center">2</div>
                    <h2 class="text-base font-bold text-gray-800">Pilih Metode Pembayaran</h2>
                </div>
                
                <?php if ($methods === []): ?>
                    <div class="p-6 text-center border border-dashed border-red-200 bg-red-50 rounded-xl">
                        <svg class="w-10 h-10 text-red-400 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <p class="text-sm font-bold text-red-600">Sistem sedang gangguan.</p>
                        <p class="text-xs text-red-500 mt-1">Belum ada metode pembayaran yang aktif saat ini.</p>
                    </div>
                <?php else: ?>
                    
                    <div id="methodList" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <?php foreach ($methods as $m): ?>
                            <?php
                                $fee = (float) $m['fee'];
                                $min = (float) ($m['min_amount'] ?? 0);
                                $levels = array_values(array_filter(json_decode((string)($m['bonus_levels'] ?? ''), true) ?: [], function ($l) {
                                    return (float) ($l['min'] ?? 0) > 0 && (float) ($l['percent'] ?? 0) > 0;
                                }));
                                usort($levels, fn ($a, $b) => (float) $a['min'] <=> (float) $b['min']);
                            ?>
                            <label class="method-card relative flex flex-col justify-between p-4 rounded-xl border-2 border-gray-100 cursor-pointer bg-white transition-all hover:border-blue-300 group" data-id="<?= (int) $m['id'] ?>">
                                <!-- Radio Input Hidden -->
                                <input type="radio" name="method_id" value="<?= (int) $m['id'] ?>" required class="peer hidden">
                                
                                <!-- Active Indicator Check -->
                                <div class="absolute top-4 right-4 w-5 h-5 rounded-full border-2 border-gray-300 peer-checked:border-blue-500 peer-checked:bg-blue-500 flex items-center justify-center transition-colors">
                                    <svg class="w-3 h-3 text-white opacity-0 peer-checked:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                </div>
                                
                                <div class="flex items-center gap-3 mb-4 pr-6">
                                    <div class="w-10 h-10 rounded-lg flex items-center justify-center text-white text-lg font-black shrink-0 shadow-sm" style="background:linear-gradient(135deg, var(--primary), #4338ca)">
                                        <?= e(strtoupper(substr((string) $m['name'], 0, 1))) ?>
                                    </div>
                                    <div>
                                        <div class="font-bold text-sm text-gray-900 leading-tight"><?= e($m['name']) ?></div>
                                        <div class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mt-0.5"><?= e($m['gateway']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="flex flex-wrap gap-2 mt-auto">
                                    <?php if ($fee > 0): ?>
                                        <span class="text-[10px] px-2 py-1 rounded bg-rose-50 text-rose-600 font-bold">Biaya: <?= e(number_format($fee, 0, ',', '.')) ?></span>
                                    <?php else: ?>
                                        <span class="text-[10px] px-2 py-1 rounded bg-emerald-50 text-emerald-600 font-bold">Bebas Biaya</span>
                                    <?php endif; ?>
                                    
                                    <?php if ($min > 0): ?>
                                        <span class="text-[10px] px-2 py-1 rounded bg-gray-100 text-gray-600 font-medium">Min: <?= e(number_format($min, 0, ',', '.')) ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($levels !== []): ?>
                                    <div class="mt-3 pt-3 border-t border-gray-100 border-dashed">
                                        <div class="text-[10px] font-bold text-emerald-600 flex items-center gap-1 mb-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"></path></svg>
                                            Bonus Top-up:
                                        </div>
                                        <div class="flex flex-wrap gap-1">
    <?php foreach ($levels as $l): ?>
        <?php 
            $minVal = (float) $l['min']; 
            // Kalau di atas 1000 baru pakai 'k', kalau di bawah 1000 tampilkan angka aslinya
            $minText = $minVal >= 1000 ? ($minVal / 1000) . 'k' : $minVal;
        ?>
        <span class="text-[9px] px-1.5 py-0.5 rounded border border-emerald-200 text-emerald-600">≥ <?= e($minText) ?> : <b>+<?= e((float) $l['percent']) ?>%</b></span>
    <?php endforeach; ?>
</div>
</div>
                                <?php endif; ?>
                                
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
        </form>
    </div>

    <!-- Area Kanan: Ringkasan Checkout & Panduan -->
    <div class="lg:col-span-1 space-y-6">
        
        <!-- Sticky Wrapper untuk Checkout -->
        <div class="sticky top-6">
            <!-- Ringkasan Checkout (Akan dimunculkan JS saat ngetik) -->
            <div id="checkoutSummary" class="bg-white rounded-2xl shadow-lg shadow-blue-900/5 border border-blue-100 overflow-hidden hidden mb-6 transition-all duration-300">
                <div class="px-6 py-4 bg-gradient-to-r from-blue-600 to-indigo-600 text-white">
                    <h3 class="font-bold flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        Ringkasan Checkout
                    </h3>
                </div>
                
                <div class="p-6">
                    <div id="summaryError" class="hidden mb-4 p-3 bg-red-50 text-red-600 text-xs font-bold rounded-lg border border-red-200"></div>
                    
                    <div id="summaryContent" class="space-y-3 mb-6">
                        <!-- Diisi oleh JS -->
                    </div>
                    
                    <button type="submit" form="depositForm" class="w-full px-5 py-3.5 rounded-xl text-white text-sm font-bold shadow-md hover:-translate-y-0.5 active:translate-y-0 transition-all flex items-center justify-center gap-2" style="background:var(--primary)">
                        Proses Pembayaran
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Panduan -->
            <div class="bg-gray-50/80 rounded-2xl border border-gray-100 p-6">
                <h3 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2 uppercase tracking-wider">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    Panduan Deposit
                </h3>
                <ul class="text-sm text-gray-600 space-y-3 font-medium">
                    <li class="flex items-start gap-3">
                        <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-700 text-xs font-black flex items-center justify-center shrink-0 mt-0.5">1</span>
                        <span>Masukkan nominal angka (tanpa titik).</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-700 text-xs font-black flex items-center justify-center shrink-0 mt-0.5">2</span>
                        <span>Pilih metode pembayaran yang tersedia.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-700 text-xs font-black flex items-center justify-center shrink-0 mt-0.5">3</span>
                        <span>Klik <b class="text-gray-800">Proses Pembayaran</b> dan selesaikan transfer sesuai instruksi invoice.</span>
                    </li>
                </ul>
            </div>
        </div>
        
    </div>
</div>

<?php if ($methods !== []): ?>
<script>
// Data Bonus dari PHP
const bonusData = <?= json_encode(array_map(function($m) {
    $levels = json_decode((string)($m['bonus_levels'] ?? ''), true) ?: [];
    return ['id' => (int)$m['id'], 'fee' => (float)$m['fee'], 'min' => (float)($m['min_amount'] ?? 0), 'levels' => array_values(array_filter($levels, function($l) {
        return (float)($l['min'] ?? 0) > 0 && (float)($l['percent'] ?? 0) > 0;
    }))];
}, $methods), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

const amountInput = document.getElementById('amountInput');
const methodInputs = document.querySelectorAll('input[name="method_id"]');
const checkoutSummary = document.getElementById('checkoutSummary');
const summaryContent = document.getElementById('summaryContent');
const summaryError = document.getElementById('summaryError');
const submitBtn = document.querySelector('button[form="depositForm"]');

// Format Rupiah (Pemisah Ribuan) saat mengetik
amountInput.addEventListener('keyup', function(e) {
    // Hanya ambil angka
    let val = this.value.replace(/[^0-9]/g, '');
    if(val) {
        this.value = parseInt(val, 10).toLocaleString('id-ID');
    } else {
        this.value = '';
    }
    calcSummary();
});

// Kembalikan ke format angka bersih saat disubmit (agar PHP tidak bingung dengan titik)
document.getElementById('depositForm').addEventListener('submit', function() {
    amountInput.value = amountInput.value.replace(/[^0-9]/g, '');
});

// Quick Amount Chips
document.querySelectorAll('.chip-amount').forEach(chip => {
    chip.addEventListener('click', () => {
        let amount = parseInt(chip.dataset.amount, 10);
        amountInput.value = amount.toLocaleString('id-ID');
        calcSummary();
    });
});

// Select Method Highlight & Trigger Summary
methodInputs.forEach(el => {
    el.addEventListener('change', () => {
        // Reset styles for all cards
        document.querySelectorAll('.method-card').forEach(c => {
            c.classList.remove('border-blue-500', 'bg-blue-50/30', 'ring-4', 'ring-blue-100');
            c.classList.add('border-gray-100');
        });
        
        // Add active style to selected card
        if(el.checked) {
            const card = el.closest('.method-card');
            card.classList.remove('border-gray-100');
            card.classList.add('border-blue-500', 'bg-blue-50/30', 'ring-4', 'ring-blue-100');
        }
        
        calcSummary();
    });
});

function getSelectedMethod() {
    const checked = document.querySelector('input[name="method_id"]:checked');
    return checked ? parseInt(checked.value || '0') : 0;
}

function calcSummary() {
    // Ambil angka bersih tanpa titik
    const cleanAmountStr = amountInput.value.replace(/[^0-9]/g, '');
    const amount = parseFloat(cleanAmountStr || 0);
    const methodId = getSelectedMethod();
    
    // Sembunyikan summary jika belum ada nominal dan metode
    if (amount <= 0 || methodId <= 0) { 
        checkoutSummary.classList.add('hidden'); 
        return; 
    }
    
    const m = bonusData.find(x => x.id === methodId);
    if (!m) { 
        checkoutSummary.classList.add('hidden'); 
        return; 
    }

    checkoutSummary.classList.remove('hidden');

    // Validasi Minimal Deposit
    if (m.min > 0 && amount < m.min) {
        summaryError.innerHTML = 'Gagal! Minimal deposit untuk metode ini adalah <b>' + formatIDR(m.min) + '</b>.';
        summaryError.classList.remove('hidden');
        summaryContent.classList.add('hidden');
        submitBtn.disabled = true;
        submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
        return;
    } else {
        summaryError.classList.add('hidden');
        summaryContent.classList.remove('hidden');
        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
    }

    // Kalkulasi Biaya
    let totalPay = amount;
    let html = '';
    
    // Baris Nominal
    html += '<div class="flex justify-between items-center text-sm"><span class="text-gray-500 font-medium">Nominal</span><span class="font-bold text-gray-800">' + formatIDR(amount) + '</span></div>';

    // Baris Fee
    if (m.fee > 0) {
        totalPay += m.fee;
        html += '<div class="flex justify-between items-center text-sm"><span class="text-gray-500 font-medium">Biaya Admin (Fee)</span><span class="font-bold text-red-500">+' + formatIDR(m.fee) + '</span></div>';
    }

    // Hitung Bonus
    let bonusAmt = 0;
    let best = null;
    for (const lv of m.levels) {
        const min = parseFloat(lv.min);
        if (amount >= min && (!best || min > best.min)) best = lv;
    }
    if (best) {
        bonusAmt = amount * parseFloat(best.percent) / 100;
        html += '<div class="flex justify-between items-center text-sm"><span class="text-emerald-600 font-bold">Bonus Top-up (' + best.percent + '%)</span><span class="font-bold text-emerald-600">+' + formatIDR(bonusAmt) + '</span></div>';
    }

    const totalIn = amount + bonusAmt;
    
    // Separator
    html += '<div class="border-t border-gray-200 border-dashed my-3"></div>';
    
    // Total Bayar
    html += '<div class="flex justify-between items-center"><span class="text-base font-bold text-gray-800">Total Bayar</span><span class="text-2xl font-black" style="color:var(--primary)">' + formatIDR(totalPay) + '</span></div>';
    
    // Saldo Diterima
    if(bonusAmt > 0) {
        html += '<div class="mt-3 p-3 bg-emerald-50 rounded-lg flex justify-between items-center border border-emerald-100"><span class="text-xs font-bold text-emerald-800">Total Saldo Masuk</span><span class="text-base font-black text-emerald-600">' + formatIDR(totalIn) + '</span></div>';
    }

    summaryContent.innerHTML = html;
}

function formatIDR(n) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {maximumFractionDigits:0}).format(n);
}
</script>
<?php endif; ?>

<?php endif; ?>
<?php
user_footer();