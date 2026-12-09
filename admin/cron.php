<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$base = rtrim((string) setting('app_url', ''), '/');
if ($base === '') {
    $base = rtrim((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), '/');
}
$cronKey = trim((string) setting('cron_key', ''));

$jobs = [
    'services' => [
        'name' => 'Sync Layanan',
        'desc' => 'Sinkronisasi daftar layanan & harga dari provider.',
        'schedule' => 'Setiap 6 jam (atau manual setelah provider update)',
        'cli' => 'php cron/cron.php services',
    ],
    'orders' => [
        'name' => 'Refresh Pesanan',
        'desc' => 'Cek status pesanan & update progress dari provider.',
        'schedule' => 'Setiap 1 menit',
        'cli' => 'php cron/cron.php orders',
    ],
    'refills' => [
        'name' => 'Refresh Refill',
        'desc' => 'Cek status refill yang sedang berjalan.',
        'schedule' => 'Setiap 1 menit',
        'cli' => 'php cron/cron.php refills',
    ],
    'monitor' => [
        'name' => 'Monitor Provider',
        'desc' => 'Cek saldo/batas provider & update profil.',
        'schedule' => 'Setiap 10 menit',
        'cli' => 'php cron/cron.php monitor',
    ],
    'payments' => [
        'name' => 'Maintenance Pembayaran',
        'desc' => 'Batalkan deposit pending yang sudah lewat batas waktu.',
        'schedule' => 'Setiap 5 menit',
        'cli' => 'php cron/cron.php payments',
    ],
    'cleanup' => [
        'name' => 'Bersihkan Log Lama',
        'desc' => 'Hapus log API/admin/user yang sudah lewat masa retensi agar tabel tidak membengkak tanpa batas.',
        'schedule' => 'Setiap hari (dini hari)',
        'cli' => 'php cron/cron.php cleanup',
    ],
];

$jobArg = (string) ($_GET['job'] ?? '');
$testResult = null;
if ($jobArg !== '' && in_array($jobArg, array_keys($jobs), true)) {
    if ($cronKey === '') {
        $testResult = 'Atur Cron Key dulu di menu Konfigurasi agar link HTTP bisa diakses.';
    } else {
        $url = $base . '/cron/cron.php?job=' . $jobArg . '&key=' . rawurlencode($cronKey);
        $resp = @file_get_contents($url);
        $testResult = $resp === false ? 'Gagal memanggil URL cron.' : nl2br(e($resp));
    }
}

admin_header('Cron Jobs');
?>
<?php if ($testResult !== null): ?>
    <div class="mb-6 p-3 rounded-lg bg-blue-100 text-blue-800 text-sm whitespace-pre-line">Hasil run <b><?= e($jobArg) ?></b>:<br><?= $testResult ?></div>
<?php endif; ?>

<?php if ($cronKey === ''): ?>
    <div class="mb-6 p-3 rounded-lg bg-amber-100 text-amber-800 text-sm">
        Cron Key belum diatur. Buka <a href="/admin/settings.php" class="underline font-semibold">Konfigurasi</a> dan isi "Cron Key" agar link HTTP bisa dipanggil dari server/job scheduler.
    </div>
<?php endif; ?>

<div class="admin-card overflow-hidden mb-6">
    <div class="p-5 border-b border-slate-100">
        <h2 class="font-semibold">Jadwal Cron yang Disarankan (crontab)</h2>
        <p class="text-xs text-slate-500 mt-1">Panggil melalui CLI (php path/ke/cron/cron.php) atau URL HTTP di bawah.</p>
    </div>
    <div class="table-scroll overflow-x-auto">
        <table class="w-full text-sm min-w-[760px]">
            <thead class="bg-slate-50 text-left text-slate-500">
                <tr><th class="px-4 py-3">Layanan</th><th class="px-4 py-3">Deskripsi</th><th class="px-4 py-3">Jadwal</th><th class="px-4 py-3">Link HTTP</th><th class="px-4 py-3">CLI</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($jobs as $j => $jv): ?>
                <tr>
                    <td class="px-4 py-3 font-semibold"><?= e($jv['name']) ?></td>
                    <td class="px-4 py-3 text-slate-500 text-xs"><?= e($jv['desc']) ?></td>
                    <td class="px-4 py-3 text-xs text-slate-500"><?= e($jv['schedule']) ?></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1">
                            <code class="text-[11px] bg-slate-50 border border-slate-100 rounded px-1 py-0.5 break-all"><?= e($base . '/cron/cron.php?job=' . $j . ($cronKey !== '' ? '&key=' . rawurlencode($cronKey) : '&key=...')) ?></code>
                            <button onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent).then(()=>{this.textContent='OK';setTimeout(()=>this.textContent='Salin',1200)})" class="text-primary text-xs underline shrink-0">Salin</button>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1">
                            <code class="text-[11px] bg-slate-50 border border-slate-100 rounded px-1 py-0.5"><?= e($jv['cli']) ?></code>
                            <button onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent).then(()=>{this.textContent='OK';setTimeout(()=>this.textContent='Salin',1200)})" class="text-primary text-xs underline shrink-0">Salin</button>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <a href="/admin/cron.php?job=<?= e($j) ?>" class="px-2 py-1 text-xs rounded-lg text-white" style="background:var(--primary)">Run</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="admin-card p-5 text-sm">
    <h3 class="font-semibold mb-2">Contoh crontab (Linux)</h3>
    <pre class="bg-slate-900 text-green-300 rounded-lg p-4 text-xs overflow-x-auto"><?= e(
"* * * * * cd " . dirname(__DIR__) . " && php cron/cron.php orders
* * * * * cd " . dirname(__DIR__) . " && php cron/cron.php refills
*/5 * * * * cd " . dirname(__DIR__) . " && php cron/cron.php payments
*/10 * * * * cd " . dirname(__DIR__) . " && php cron/cron.php monitor
0 */6 * * * cd " . dirname(__DIR__) . " && php cron/cron.php services
0 3 * * * cd " . dirname(__DIR__) . " && php cron/cron.php cleanup
") ?></pre>
    <p class="text-xs text-slate-500 mt-3">Pada hosting shared yang tidak punya akses crontab, gunakan layanan cron job eksternal (cron-job.org, EasyCron, dll.) dengan <b>URL HTTP</b> di atas sebagai endpoint.</p>
</div>
<?php
admin_footer();