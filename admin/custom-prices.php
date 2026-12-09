<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $serviceIds = array_values(array_filter(array_map('intval', (array) ($_POST['services'] ?? []))));
        $allServices = (int) ($_POST['all_services'] ?? 0) === 1;
        $userId = (int) ($_POST['user_id'] ?? 0);
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $priceType = (string) ($_POST['price_type'] ?? 'flat') === 'percent' ? 'percent' : 'flat';
        $price = (float) ($_POST['special_price'] ?? 0);

        if ($allServices) {
            $serviceIds = array_map('intval', array_column($pdo->query('SELECT id FROM services')->fetchAll(), 'id'));
        }

        if ($serviceIds === [] || $price <= 0) {
            flash('success', 'Pilih minimal satu layanan dan isi nilai harga.');
            redirect('/admin/custom-prices.php');
        }

        $insert = $pdo->prepare(
            'INSERT INTO custom_prices (user_id, user_group_id, service_id, special_price, price_type)
             VALUES (:uid, :gid, :sid, :p, :pt)'
        );
        $n = 0;
        try {
            foreach ($serviceIds as $serviceId) {
                $insert->execute([
                    ':uid' => $userId > 0 ? $userId : null,
                    ':gid' => $groupId > 0 ? $groupId : null,
                    ':sid' => $serviceId,
                    ':p' => $price,
                    ':pt' => $priceType,
                ]);
                $n++;
            }
        } catch (Throwable $e) {
            flash('success', 'Gagal menyimpan: pastikan user/grup layanan masih valid. (' . $e->getMessage() . ')');
            redirect('/admin/custom-prices.php');
        }
        logAdmin((int) $me['id'], 'create ' . $n . ' custom price', 'custom_prices');
        flash('success', $n . ' harga khusus dibuat.');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM custom_prices WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete custom price #' . $id, 'custom_prices', (string) $id);
        flash('success', 'Harga khusus dihapus.');
    }

    redirect('/admin/custom-prices.php');
}

$services = $pdo->query('SELECT id, name FROM services ORDER BY id ASC LIMIT 500')->fetchAll();
$users = $pdo->query('SELECT id, name, username FROM users ORDER BY id ASC LIMIT 500')->fetchAll();
$groups = $pdo->query('SELECT * FROM user_groups ORDER BY id ASC')->fetchAll();

$prices = $pdo->query(
    'SELECT cp.*, s.name AS service_name, u.name, u.username, g.name AS group_name
       FROM custom_prices cp
       LEFT JOIN services s ON s.id = cp.service_id
       LEFT JOIN users u ON u.id = cp.user_id
       LEFT JOIN user_groups g ON g.id = cp.user_group_id
      ORDER BY cp.id DESC LIMIT 300'
)->fetchAll();

admin_header('Harga Khusus');
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="admin-card p-6">
        <h2 class="font-semibold mb-4">Tambah Harga Khusus</h2>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <div><label class="block text-sm font-medium mb-1">Tipe Harga</label>
                <select name="price_type" id="priceType" class="w-full admin-input">
                    <option value="flat">Flat (harga per unit tetap)</option>
                    <option value="percent">Diskon % (potongan dari harga normal)</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Layanan (bisa banyak sekaligus / massal)</label>
                <label class="flex items-center gap-2 text-xs mb-1 text-primary">
                    <input type="checkbox" name="all_services" value="1" id="allServicesCheck"> Semua layanan
                </label>
                <input type="search" id="serviceFilter" placeholder="Cari layanan (nama / ID)..." class="w-full admin-input mb-2">
                <div class="border border-slate-200 rounded-lg max-h-52 overflow-y-auto p-2 space-y-1" id="serviceList">
                    <?php foreach ($services as $s): ?>
                        <label class="flex items-center gap-2 text-xs service-item">
                            <input type="checkbox" name="services[]" value="<?= (int) $s['id'] ?>" class="service-cb">
                            <span class="truncate">#<?= (int) $s['id'] ?> - <?= e($s['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><label class="block text-sm font-medium mb-1">User (opsional)</label>
                    <select name="user_id" class="w-full admin-input">
                        <option value="0">-- Semua --</option>
                        <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e(userDisplayName($u)) ?> (@<?= e($u['username']) ?>)</option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="block text-sm font-medium mb-1">Grup (opsional)</label>
                    <select name="group_id" class="w-full admin-input">
                        <option value="0">-- Semua --</option>
                        <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div><label class="block text-sm font-medium mb-1" id="priceLabel">Harga per unit (Rp)</label>
                <input type="number" name="special_price" id="priceInput" min="0" step="1" required class="w-full admin-input">
                <p class="text-xs text-slate-400 mt-1" id="priceHint">Harga flat per 1 unit layanan.</p>
            </div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan (massal)</button>
        </form>
    </div>

    <div class="admin-card overflow-hidden overflow-x-auto table-scroll">
        <table class="w-full text-sm min-w-[700px]">
            <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">Layanan</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Nilai</th><th class="px-4 py-3"></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($prices === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada harga khusus.</td></tr><?php endif; ?>
                <?php foreach ($prices as $p): ?>
                <tr>
                    <td class="px-4 py-3"><?= e($p['service_name'] ?? '#'.$p['service_id']) ?></td>
                    <td class="px-4 py-3 text-slate-500">
                        <?php if (!empty($p['username'])): ?>
                            <?= e(userDisplayName($p)) ?> <span class="text-[10px] text-slate-400">(@<?= e($p['username']) ?>)</span>
                        <?php else: ?>
                            <?= e($p['group_name'] ?? 'Semua') ?>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded-md text-xs font-medium <?= $p['price_type'] === 'percent' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700' ?>"><?= $p['price_type'] === 'percent' ? 'DISKON' : 'FLAT' ?></span>
                    </td>
                    <td class="px-4 py-3 font-semibold"><?= $p['price_type'] === 'percent' ? e($p['special_price'] . '%') : e(money($p['special_price'])) ?></td>
                    <td class="px-4 py-3">
                        <form method="post" onsubmit="return confirm('Hapus?')">
                            <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button class="px-2 py-1 rounded-md bg-red-50 text-red-600 hover:bg-red-100 text-xs font-medium transition-colors">Hapus</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
const typeSel = document.getElementById('priceType');
const priceLabel = document.getElementById('priceLabel');
const priceHint = document.getElementById('priceHint');
function updatePriceLabel() {
    if (typeSel.value === 'percent') {
        priceLabel.textContent = 'Diskon (%)';
        priceHint.textContent = 'Persentase potongan dari harga normal layanan. Contoh: 10 = diskon 10%.';
    } else {
        priceLabel.textContent = 'Harga per unit (Rp)';
        priceHint.textContent = 'Harga flat per 1 unit layanan.';
    }
}
typeSel.addEventListener('change', updatePriceLabel);
updatePriceLabel();

const allBox = document.getElementById('allServicesCheck');
const cbs = Array.from(document.querySelectorAll('.service-cb'));
allBox.addEventListener('change', function () {
    cbs.forEach(c => c.checked = allBox.checked);
});
cbs.forEach(c => c.addEventListener('change', function () {
    if (!c.checked && allBox.checked) allBox.checked = false;
}));

const filterBox = document.getElementById('serviceFilter');
const items = Array.from(document.querySelectorAll('.service-item'));
filterBox.addEventListener('input', function () {
    const q = filterBox.value.trim().toLowerCase();
    items.forEach(item => {
        item.style.display = item.textContent.toLowerCase().includes(q) ? 'flex' : 'none';
    });
});
</script>
<?php
admin_footer();