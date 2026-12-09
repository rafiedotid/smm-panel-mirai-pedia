<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'update_price') {
        $price = (float) ($_POST['price'] ?? 0);
        $priceUnit = max(1, (int) ($_POST['price_unit'] ?? 1000));
        $status = isset($_POST['status']) ? 1 : 0;
        $pdo->prepare('UPDATE services SET price = :p, price_unit = :pu, status = :s, updated_at = NOW() WHERE id = :id')
            ->execute([':p' => max(0, $price), ':pu' => $priceUnit, ':s' => $status, ':id' => $id]);
        logAdmin((int) $me['id'], 'update service #' . $id, 'services', (string) $id);
        flash('success', 'Service diperbarui.');
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM services WHERE id = :id')->execute([':id' => $id]);
        logAdmin((int) $me['id'], 'delete service #' . $id, 'services', (string) $id);
        flash('success', 'Service dihapus.');
    }

    if ($action === 'sync') {
        require_once dirname(__DIR__) . '/includes/ProviderClient.php';
        require_once dirname(__DIR__) . '/includes/MiraiPediaProvider.php';
        require_once dirname(__DIR__) . '/includes/ProviderService.php';
        try {
            $providerId = (int) ($_POST['provider_id'] ?? 0);
            $client = MiraiPediaProvider::resource();
            $count = (new ProviderService())->syncServices($client, $providerId);
            logAdmin((int) $me['id'], 'sync services (' . $count . ')', 'services');
            flash('success', "Sinkronisasi selesai: $count layanan.");
        } catch (Throwable $e) {
            flash('success', 'Sinkronisasi gagal: ' . $e->getMessage());
        }
    }

    redirect('/admin/services.php');
}

$providers = $pdo->query('SELECT id, name FROM providers WHERE status = 1')->fetchAll();
$providerFilter = (int) ($_GET['provider'] ?? 0);
$categoryFilter = (int) ($_GET['category'] ?? 0);
$statusFilter = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));

$where = ' WHERE 1 = 1';
$params = [];
if ($providerFilter > 0) { $where .= ' AND s.provider_id = :pid'; $params[':pid'] = $providerFilter; }
if ($categoryFilter > 0) { $where .= ' AND s.category_id = :cid'; $params[':cid'] = $categoryFilter; }
if ($statusFilter === 'active') { $where .= ' AND s.status = 1'; }
if ($statusFilter === 'inactive') { $where .= ' AND s.status = 0'; }
if ($search !== '') {
    $where .= multiSearch($search, [['s.name', 'like'], ['s.provider_service_id', 'like'], ['s.id', 'eq']], 'q', $params);
}

$from = 'FROM services s LEFT JOIN categories c ON c.id = s.category_id LEFT JOIN providers p ON p.id = s.provider_id';

$stmt = $pdo->prepare('SELECT COUNT(*) ' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(s.price), 0) AS price_total, COALESCE(SUM(s.provider_price), 0) AS cost_total, SUM(s.status = 1) AS active_n ' . $from . $where);
$stmt->execute($params);
$sum = $stmt->fetch();

$pg = paginate($total, 25);
$stmt = $pdo->prepare('SELECT s.*, c.name AS category, p.name AS provider_name ' . $from . $where . ' ORDER BY s.id DESC LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $pg['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$services = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

admin_header('Layanan');
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Layanan (filter)</div>
            <div class="stat-icon bg-slate-100 text-slate-500"><?= icon('layers', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-slate-800"><?= number_format((int) $sum['n']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Aktif</div>
            <div class="stat-icon bg-emerald-50 text-emerald-500"><?= icon('check', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= number_format((int) $sum['active_n']) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Harga Jual</div>
            <div class="stat-icon" style="background:color-mix(in srgb,var(--primary) 10%,white);color:var(--primary)"><?= icon('trend', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black" style="color:var(--primary)"><?= e(money($sum['price_total'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="flex items-center justify-between mb-2">
            <div class="text-sm font-medium text-slate-500">Total Cost Provider</div>
            <div class="stat-icon bg-amber-50 text-amber-500"><?= icon('calc', 'w-4 h-4') ?></div>
        </div>
        <div class="text-2xl font-black text-amber-500"><?= e(money($sum['cost_total'])) ?></div>
    </div>
</div>

<form class="filter-card flex flex-wrap gap-2 items-center">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari (pisahkan dgn koma untuk multi)..." class="admin-input text-sm max-w-xs">
    <select name="provider" class="admin-input text-sm max-w-[12rem]">
        <option value="0">Semua provider</option>
        <?php foreach ($providers as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $providerFilter === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="category" class="admin-input text-sm max-w-[12rem]">
        <option value="0">Semua kategori</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $categoryFilter === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" class="admin-input text-sm max-w-[10rem]">
        <option value="">Semua status</option>
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
    </select>
    <button class="admin-btn-primary text-sm" style="background:var(--primary)">Filter</button>
    <a href="/admin/services.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500 text-sm">Reset</a>
</form>

<div class="admin-card p-5 flex flex-wrap items-center gap-4 mt-6">
    <div class="flex-1 min-w-[200px]">
        <h2 class="font-semibold text-sm">Sinkronisasi Layanan dari Provider</h2>
        <p class="text-xs text-slate-400 mt-0.5">Menarik daftar layanan terbaru dari provider (tambah baru &amp; perbarui harga/cost).</p>
    </div>
    <form method="post" class="flex flex-wrap items-center gap-2">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="sync">
        <select name="provider_id" required class="admin-input text-sm">
            <?php foreach ($providers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="admin-btn-primary text-sm font-semibold" style="background:var(--primary)">Sync dari Provider</button>
    </form>
</div>

<div class="admin-card overflow-hidden overflow-x-auto table-scroll mt-6">
    <table class="w-full text-sm min-w-[1100px]" data-multiselect="1">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr>
                <th class="px-4 py-3">ID</th><th class="px-4 py-3">Layanan</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Provider</th><th class="px-4 py-3">Min/Max</th><th class="px-4 py-3">Harga Jual</th><th class="px-4 py-3">Cost</th><th class="px-4 py-3">Margin</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($services === []): ?><tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">Tidak ada layanan. Jalankan sync.</td></tr><?php endif; ?>
            <?php foreach ($services as $s):
                $providerPrice = (float) $s['provider_price'];
                $unitScale = (int) $s['price_unit'] === 1000 ? 1000 : 1;
                $profitPerUnit = (float) $s['price'] - $providerPrice;
                $margin = 0;
                if ($providerPrice > 0) {
                    $margin = round(($profitPerUnit / $providerPrice) * 100, 1);
                }
            ?>
            <tr>
                <td class="px-4 py-3" data-copy-key="id">#<?= (int) $s['id'] ?></td>
                <td class="px-4 py-3 max-w-[250px]" data-copy-key="name">
                    <div class="font-medium truncate" title="<?= e($s['name']) ?>"><?= e($s['name']) ?></div>
                    <div class="text-xs text-slate-400" data-copy-key="ref"><?= e($s['type']) ?> · ref:<?= e($s['provider_service_id']) ?></div>
                </td>
                <td class="px-4 py-3 text-slate-500" data-copy-key="category"><?= e($s['category'] ?? '-') ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($s['provider_name']) ?></td>
                <td class="px-4 py-3"><?= (int) $s['min'] ?>-<?= (int) $s['max'] ?></td>
                <td class="px-4 py-3">
                    <div class="font-semibold text-slate-800" data-copy-key="price"><?= e(money((float) $s['price'])) ?><span class="text-[10px] font-normal text-slate-400"> /<?= $unitScale ?></span></div>
                </td>
                <td class="px-4 py-3 text-slate-500" data-copy-key="cost"><?= e(money($providerPrice)) ?><span class="text-slate-400 text-[10px]"> /<?= $unitScale ?></span></td>
                <td class="px-4 py-3">
                    <?php if ($providerPrice > 0): ?>
                        <span class="admin-badge <?= $margin < 0 ? 'admin-badge-red' : 'admin-badge-green' ?>"><?= $margin < 0 ? '' : '+' ?><?= e(number_format($margin, 1)) ?>%</span>
                        <div class="text-[10px] text-slate-400 mt-0.5"><?= $profitPerUnit < 0 ? '' : '+' ?><?= e(money($profitPerUnit)) ?>/<?= $unitScale ?></div>
                    <?php else: ?>
                        <span class="text-slate-400 text-xs">-</span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3"><?= (int) $s['status'] === 1 ? '<span class="admin-badge admin-badge-green">Aktif</span>' : '<span class="admin-badge admin-badge-red">Nonaktif</span>' ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button type="button" class="admin-btn-ghost text-xs" onclick="toggleEdit(<?= (int) $s['id'] ?>)">Edit</button>
                    <form method="post" class="inline" onsubmit="return confirm('Hapus layanan ini?')">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                        <button class="admin-btn-danger text-xs">Hapus</button>
                    </form>
                </td>
            </tr>
            <tr id="edit-row-<?= (int) $s['id'] ?>" class="hidden bg-slate-50/60">
                <td colspan="10" class="px-4 py-4">
                    <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end max-w-4xl">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="update_price">
                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                        <div><label class="block text-xs font-medium text-slate-500 mb-1">Harga Jual (Rp)</label><input type="number" name="price" value="<?= e($s['price']) ?>" step="any" min="0" class="w-full admin-input"></div>
                        <div><label class="block text-xs font-medium text-slate-500 mb-1">Basis Harga</label>
                            <select name="price_unit" class="w-full admin-input">
                                <option value="1000" <?= (int) $s['price_unit'] === 1000 ? 'selected' : '' ?>>per 1000</option>
                                <option value="1" <?= (int) $s['price_unit'] === 1 ? 'selected' : '' ?>>per 1</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-3 pb-1">
                            <label class="flex items-center gap-2 text-sm whitespace-nowrap"><input type="checkbox" name="status" <?= (int) $s['status'] === 1 ? 'checked' : '' ?> class="w-4 h-4"> Aktif</label>
                            <button class="admin-btn-primary text-sm" style="background:var(--primary)">Simpan</button>
                            <button type="button" class="admin-btn-ghost text-sm" onclick="toggleEdit(<?= (int) $s['id'] ?>)">Batal</button>
                        </div>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php renderPagination($pg, '/admin/services.php'); ?>
<script>
function toggleEdit(id){
    const el = document.getElementById('edit-row-' + id);
    if (el) el.classList.toggle('hidden');
}
</script>
<?php
admin_footer();