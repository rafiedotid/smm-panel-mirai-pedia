<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    foreach ($_POST['gateway'] ?? [] as $key => $value) {
        $key = trim((string) $key);
        if ($key === '') continue;
        $value = trim((string) $value);
        if ($value === '') {
            // Kosong = pakai fallback config.php
            $pdo->prepare('DELETE FROM site_settings WHERE skey = :k')->execute([':k' => $key]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM site_settings WHERE skey = :k');
            $stmt->execute([':k' => $key]);
            if ($stmt->fetch()) {
                $pdo->prepare('UPDATE site_settings SET svalue = :v WHERE skey = :k')
                    ->execute([':v' => $value, ':k' => $key]);
            } else {
                $pdo->prepare('INSERT INTO site_settings (skey, svalue) VALUES (:k, :v)')
                    ->execute([':k' => $key, ':v' => $value]);
            }
        }
    }
    logAdmin((int) $me['id'], 'update payment gateway settings');
    flash('success', 'Kredensial gateway disimpan.');
    redirect('/admin/payment-gateways.php');
}

$appCfg = require dirname(__DIR__) . '/config/config.php';
$base = rtrim((string) setting('app_url', $appCfg['app']['url'] ?? ''), '/');

$duitku = $appCfg['payment']['duitku'] ?? [];
$paydisini = $appCfg['payment']['paydisini'] ?? [];

admin_header('Payment Gateway');
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    <div class="admin-card p-6">
        <h2 class="font-semibold mb-1">Duitku</h2>
        <p class="text-xs text-slate-400 mb-4">Kosongkan untuk fallback ke <code>config.php</code>.</p>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <div><label class="block text-sm font-medium mb-1">Merchant Code</label>
                <input type="text" name="gateway[duitku_merchant_code]" value="<?= e((string) setting('duitku_merchant_code', '')) ?>" placeholder="<?= e((string) ($duitku['merchant_code'] ?? '')) ?>" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">API Key</label>
                <input type="text" name="gateway[duitku_api_key]" value="<?= e((string) setting('duitku_api_key', '')) ?>" placeholder="<?= e((string) ($duitku['api_key'] ?? '')) ?>" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Environment</label>
                <select name="gateway[duitku_env]" class="w-full admin-input">
                    <?php $cur = (string) setting('duitku_env', $duitku['env'] ?? 'sandbox'); ?>
                    <option value="sandbox" <?= $cur === 'sandbox' ? 'selected' : '' ?>>Sandbox</option>
                    <option value="production" <?= $cur === 'production' ? 'selected' : '' ?>>Production</option>
                </select>
            </div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan Duitku</button>
        </form>
    </div>

    <div class="admin-card p-6">
        <h2 class="font-semibold mb-1">PayDisini</h2>
        <p class="text-xs text-slate-400 mb-4">Kosongkan untuk fallback ke <code>config.php</code>.</p>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <div><label class="block text-sm font-medium mb-1">API Key</label>
                <input type="text" name="gateway[paydisini_api_key]" value="<?= e((string) setting('paydisini_api_key', '')) ?>" placeholder="<?= e((string) ($paydisini['api_key'] ?? '')) ?>" class="w-full admin-input"></div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan PayDisini</button>
        </form>
    </div>

    <div class="admin-card p-6 lg:col-span-2">
        <h2 class="font-semibold mb-3">Callback URL</h2>
        <p class="text-xs text-slate-400 mb-3">Daftarkan URL ini di dashboard gateway (Duitku / PayDisini) supaya pembayaran otomatis terverifikasi.</p>
        <div class="space-y-2 text-sm">
            <div class="flex items-center justify-between gap-2 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2">
                <span class="font-medium text-slate-600">Duitku</span>
                <code class="text-xs text-primary break-all"><?= e($base) ?>/callbacks/duitku.php</code>
            </div>
            <div class="flex items-center justify-between gap-2 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2">
                <span class="font-medium text-slate-600">PayDisini</span>
                <code class="text-xs text-primary break-all"><?= e($base) ?>/callbacks/paydisini.php</code>
            </div>
        </div>
    </div>

</div>
<?php
admin_footer();