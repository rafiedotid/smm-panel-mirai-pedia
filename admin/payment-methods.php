<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'create') {
        $type = (string) ($_POST['type'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        $name = trim((string) ($_POST['name'] ?? ''));
        $fee = (float) ($_POST['fee'] ?? 0);
        $minAmount = (float) ($_POST['min_amount'] ?? 0);
        $accountInfo = trim((string) ($_POST['account_info'] ?? ''));
        $bonusLevels = trim((string) ($_POST['bonus_levels'] ?? ''));

        if ($type === 'manual') {
            if ($name === '' || $accountInfo === '') {
                flash('success', 'Nama dan instruksi wajib diisi untuk metode manual.');
                redirect('/admin/payment-methods.php');
            }
            $pdo->prepare('INSERT INTO payment_methods (gateway, type, name, code, account_info, fee, min_amount, bonus_levels, is_active, sort) VALUES (\'manual\', \'manual\', :n, \'MANUAL\', :ai, :f, :ma, :bl, 1, 0)')
                ->execute([':n' => $name, ':ai' => $accountInfo, ':f' => $fee, ':ma' => $minAmount, ':bl' => $bonusLevels]);
        } else {
            $gateway = strtolower(trim((string) ($_POST['gateway'] ?? '')));
            $code = trim((string) ($_POST['code'] ?? ''));
            if (in_array($gateway, ['duitku', 'paydisini'], true) && $name !== '' && $code !== '') {
                $pdo->prepare('INSERT INTO payment_methods (gateway, type, name, code, fee, min_amount, bonus_levels, is_active, sort) VALUES (:g, \'auto\', :n, :c, :f, :ma, :bl, 1, 0)')
                    ->execute([':g' => $gateway, ':n' => $name, ':c' => $code, ':f' => $fee, ':ma' => $minAmount, ':bl' => $bonusLevels]);
            } else {
                flash('success', 'Gateway, nama, dan kode wajib diisi.');
                redirect('/admin/payment-methods.php');
            }
        }
        logAdmin((int) $me['id'], 'create payment method ' . $name, 'payment_methods');
        flash('success', 'Metode pembayaran dibuat.');
    }

    if ($action === 'update') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $fee = (float) ($_POST['fee'] ?? 0);
        $minAmount = (float) ($_POST['min_amount'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;
        $accountInfo = (string) ($_POST['account_info'] ?? '');
        $bonusLevels = trim((string) ($_POST['bonus_levels'] ?? ''));
        $pdo->prepare('UPDATE payment_methods SET name = :n, fee = :f, is_active = :a, account_info = :ai, min_amount = :ma, bonus_levels = :bl WHERE id = :id')
            ->execute([':n' => $name, ':f' => $fee, ':a' => $active, ':ai' => $accountInfo, ':ma' => $minAmount, ':bl' => $bonusLevels, ':id' => $id]);
        logAdmin((int) $me['id'], 'update payment method #' . $id, 'payment_methods', (string) $id);
        flash('success', 'Metode diperbarui.');
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM payment_methods WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete payment method #' . $id, 'payment_methods', (string) $id);
        flash('success', 'Metode dihapus.');
    }

    redirect('/admin/payment-methods.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = ' WHERE name LIKE :s OR gateway LIKE :s2 OR code LIKE :s3';
    $params = [':s' => '%' . $search . '%', ':s2' => '%' . $search . '%', ':s3' => '%' . $search . '%'];
}
$stmt = $pdo->prepare('SELECT * FROM payment_methods' . $where . ' ORDER BY type ASC, sort ASC, id ASC');
$stmt->execute($params);
$methods = $stmt->fetchAll();

admin_header('Metode Pembayaran');
?>
<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari nama, gateway, atau kode channel..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/payment-methods.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="admin-card p-6">
        <h2 class="font-semibold mb-4">Tambah Metode</h2>
        <form method="post" class="space-y-4" id="pmForm">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <div><label class="block text-sm font-medium mb-1">Tipe</label>
                <select name="type" id="pmType" class="w-full admin-input">
                    <option value="auto">Gateway Otomatis (Duitku / PayDisini)</option>
                    <option value="manual">Manual (verifikasi admin)</option>
                </select>
            </div>
            <div id="pmGatewayWrap"><label class="block text-sm font-medium mb-1">Gateway</label>
                <select name="gateway" class="w-full admin-input">
                    <option value="duitku">Duitku</option>
                    <option value="paydisini">PayDisini</option>
                </select>
            </div>
            <div id="pmCodeWrap"><label class="block text-sm font-medium mb-1">Kode Channel</label>
                <input type="text" name="code" class="w-full admin-input"></div>
            <div><label class="block text-sm font-medium mb-1">Nama</label><input type="text" name="name" required class="w-full admin-input"></div>
            <div id="pmAccWrap" class="hidden"><label class="block text-sm font-medium mb-1">Instruksi Pembayaran</label>
                <textarea name="account_info" rows="4" class="w-full admin-input text-sm"></textarea></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><label class="block text-sm font-medium mb-1">Fee (Rp)</label><input type="number" name="fee" value="0" step="100" class="w-full admin-input"></div>
                <div><label class="block text-sm font-medium mb-1">Min. Deposit (Rp, 0 = tanpa min)</label><input type="number" name="min_amount" value="0" step="1000" class="w-full admin-input"></div>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1"><label class="block text-sm font-medium">Bonus Deposit Bertingkat</label><button type="button" onclick="addBonusRow(this)" class="text-xs text-primary underline">+ Tambah level</button></div>
                <div id="bonusRows-0" class="space-y-1.5">
                    <div class="flex items-center gap-2 text-xs">
                        <span class="text-slate-400 w-16">Min (Rp)</span><span class="text-slate-400 w-16">Bonus %</span>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-1">Contoh: min 1.000.000 → bonus 5%. Bonus tertinggi yang memenuhi syarat yang dipakai.</p>
                <input type="hidden" name="bonus_levels" id="bonusLevelsField-0" value="">
            </div>
            <button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan</button>
        </form>
    </div>

    <div class="admin-card overflow-hidden overflow-x-auto table-scroll">
        <table class="w-full text-sm min-w-[860px]">
            <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Detail</th><th class="px-4 py-3">Fee</th><th class="px-4 py-3">Min Deposit</th><th class="px-4 py-3">Bonus</th><th class="px-4 py-3">Aktif</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($methods === []): ?><tr><td colspan="8" class="px-4 py-8 text-center text-slate-400"><?= $search !== '' ? 'Tidak ada metode yang cocok.' : 'Belum ada metode pembayaran.' ?></td></tr><?php endif; ?>
                <?php foreach ($methods as $m): ?>
                <tr>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded-md text-xs font-medium <?= $m['type'] === 'manual' ? 'bg-amber-50 text-amber-700' : 'bg-blue-50 text-blue-700' ?>"><?= $m['type'] === 'manual' ? 'MANUAL' : e($m['gateway']) ?></span>
                    </td>
                    <td class="px-4 py-3 font-medium"><?= e($m['name']) ?></td>
                    <td class="px-4 py-3 text-xs text-slate-500 font-mono"><?= e($m['code']) ?></td>
                    <td class="px-4 py-3 text-xs"><?= e(money($m['fee'])) ?></td>
                    <td class="px-4 py-3 text-xs"><?= (float) ($m['min_amount'] ?? 0) > 0 ? e(money((float) $m['min_amount'])) : '-' ?></td>
                    <td class="px-4 py-3 text-xs"><?= !empty($m['bonus_levels']) ? 'Ya' : '-' ?></td>
                    <td class="px-4 py-3"><?= (int) $m['is_active'] === 1 ? '<span class="admin-badge admin-badge-green">Aktif</span>' : '<span class="admin-badge admin-badge-red">Nonaktif</span>' ?></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <button type="button" onclick="toggleEdit(<?= (int) $m['id'] ?>)" class="admin-btn-ghost text-xs">Edit</button>
                        <form method="post" class="inline" onsubmit="return confirm('Hapus metode ini?')">
                            <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                            <button class="admin-btn-danger text-xs">Hapus</button>
                        </form>
                    </td>
                </tr>
                <tr id="edit-row-<?= (int) $m['id'] ?>" class="hidden bg-slate-50/60">
                    <td colspan="8" class="px-4 py-4">
                        <form method="post" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end max-w-5xl">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Nama</label><input type="text" name="name" value="<?= e($m['name']) ?>" required class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Fee (Rp)</label><input type="number" name="fee" value="<?= e($m['fee']) ?>" step="100" class="w-full admin-input"></div>
                            <div><label class="block text-xs font-medium text-slate-500 mb-1">Min Deposit (Rp)</label><input type="number" name="min_amount" value="<?= e($m['min_amount'] ?? 0) ?>" step="1000" class="w-full admin-input"></div>
                            <div class="flex items-center gap-2 pb-1">
                                <label class="flex items-center gap-2 text-sm whitespace-nowrap"><input type="checkbox" name="is_active" <?= (int) $m['is_active'] === 1 ? 'checked' : '' ?> class="w-4 h-4"> Aktif</label>
                                <button class="admin-btn-primary text-sm" style="background:var(--primary)">Simpan</button>
                                <button type="button" class="admin-btn-ghost text-sm" onclick="toggleEdit(<?= (int) $m['id'] ?>)">Batal</button>
                            </div>
                            <?php if ($m['type'] === 'manual'): ?>
                            <div class="md:col-span-2 lg:col-span-4"><label class="block text-xs font-medium text-slate-500 mb-1">Instruksi Pembayaran</label>
                                <textarea name="account_info" rows="3" class="w-full admin-input text-sm"><?= e($m['account_info']) ?></textarea></div>
                            <?php endif; ?>
                            <div class="md:col-span-2 lg:col-span-4">
                                <div class="flex items-center justify-between mb-1"><label class="block text-xs font-medium text-slate-500">Bonus Deposit Bertingkat</label><button type="button" onclick="addBonusRow(this)" class="text-xs text-primary underline">+ Tambah level</button></div>
                                <div id="bonusRows-<?= (int) $m['id'] ?>" class="space-y-1.5"></div>
                                <input type="hidden" name="bonus_levels" id="bonusLevelsField-<?= (int) $m['id'] ?>" value="<?= e($m['bonus_levels'] ?? '') ?>">
                                <p class="text-xs text-slate-400 mt-1">Contoh: min 1.000.000 → bonus 5%.</p>
                            </div>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
function toggleEdit(id){
    const el = document.getElementById('edit-row-' + id);
    if (el) el.classList.toggle('hidden');
}
const typeSel = document.getElementById('pmType');
const gWrap = document.getElementById('pmGatewayWrap');
const cWrap = document.getElementById('pmCodeWrap');
const aWrap = document.getElementById('pmAccWrap');
function toggle() {
    const manual = typeSel.value === 'manual';
    gWrap.classList.toggle('hidden', manual);
    cWrap.classList.toggle('hidden', manual);
    aWrap.classList.toggle('hidden', !manual);
}
typeSel.addEventListener('change', toggle);
toggle();

function bonusRowHtml(min, pct) {
    var d = document.createElement('div');
    d.className = 'flex items-center gap-2';
    d.innerHTML = '<input type="number" class="br-min px-2 py-1 border border-zinc-300 rounded-lg focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 text-xs w-24" value="' + (min||'') + '" placeholder="min">'
        + '<input type="number" class="br-pct px-2 py-1 border border-zinc-300 rounded-lg focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 text-xs w-20" value="' + (pct||'') + '" placeholder="%">'
        + '<button type="button" onclick="this.parentNode.remove()" class="px-2 py-1 rounded-md bg-red-50 text-red-600 hover:bg-red-100 text-xs font-medium transition-colors">x</button>';
    return d;
}
function addBonusRow(btn) {
    var box = btn.closest('div').parentElement.querySelector('[id^="bonusRows-"]');
    if (box) box.appendChild(bonusRowHtml('', ''));
}
function renderBonusRows(fieldId) {
    var f = document.getElementById(fieldId);
    if (!f) return;
    var box = document.getElementById('bonusRows-' + fieldId.split('-')[1]);
    if (!box) return;
    var raw = f.value;
    var arr = [];
    try { arr = JSON.parse(raw); } catch (e) { arr = []; }
    if (!Array.isArray(arr)) arr = [];
    arr.forEach(function (x) { box.appendChild(bonusRowHtml(x.min, x.percent)); });
}
function serializeBonus(form) {
    var f = form.querySelector('input[id^="bonusLevelsField-"]');
    if (!f) return;
    var box = document.getElementById('bonusRows-' + f.id.split('-')[1]);
    if (!box) return;
    var arr = [];
    box.querySelectorAll('.br-min').forEach(function (minInp) {
        var min = parseFloat(minInp.value || 0);
        var pct = parseFloat(minInp.parentNode.querySelector('.br-pct').value || 0);
        if (min > 0 && pct > 0) arr.push({ min: min, percent: pct });
    });
    arr.sort(function (a, b) { return a.min - b.min; });
    f.value = JSON.stringify(arr);
}
document.querySelectorAll('input[id^="bonusLevelsField-"]').forEach(function (f) {
    renderBonusRows(f.id);
    f.form.addEventListener('submit', function () { serializeBonus(f.form); });
});
</script>
<?php
admin_footer();