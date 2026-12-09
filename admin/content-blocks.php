<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

function blocks_get(string $key): array
{
    $raw = (string) setting($key, '');
    $arr = json_decode($raw, true);
    return is_array($arr) ? $arr : [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_order_info') {
        $titles = (array) ($_POST['info_title'] ?? []);
        $contents = (array) ($_POST['info_content'] ?? []);
        $items = [];
        foreach ($titles as $i => $t) {
            $title = trim((string) $t);
            $content = trim((string) ($contents[$i] ?? ''));
            if ($title === '') continue;
            $items[] = ['title' => $title, 'content' => $content];
        }
        saveSetting('order_info', json_encode($items, JSON_UNESCAPED_UNICODE));
        logAdmin((int) $me['id'], 'update order info blocks');
        flash('success', 'Info order disimpan.');
    }

    if ($action === 'save_banners') {
        $images = (array) ($_POST['banner_image'] ?? []);
        $links = (array) ($_POST['banner_link'] ?? []);
        $items = [];
        foreach ($images as $i => $im) {
            $image = trim((string) $im);
            if ($image === '') continue;
            $items[] = ['image' => $image, 'link' => trim((string) ($links[$i] ?? ''))];
        }
        saveSetting('home_banners', json_encode($items, JSON_UNESCAPED_UNICODE));
        logAdmin((int) $me['id'], 'update home banners');
        flash('success', 'Banner disimpan.');
    }

    redirect('/admin/content-blocks.php');
}

function saveSetting(string $key, string $value): void
{
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id FROM site_settings WHERE skey = :k');
    $stmt->execute([':k' => $key]);
    if ($stmt->fetch()) {
        $pdo->prepare('UPDATE site_settings SET svalue = :v WHERE skey = :k')->execute([':v' => $value, ':k' => $key]);
    } else {
        $pdo->prepare('INSERT INTO site_settings (skey, svalue) VALUES (:k, :v)')->execute([':k' => $key, ':v' => $value]);
    }
}

$orderInfos = blocks_get('order_info');
$banners = blocks_get('home_banners');

admin_header('Konten & Banner');
adminRichAssets();
?>
<template id="qlToolbarTpl">
    <span class="ql-formats">
        <select class="ql-header"><option value="1"></option><option value="2"></option><option value="3"></option><option selected></option></select>
    </span>
    <span class="ql-formats">
        <button class="ql-bold"></button><button class="ql-italic"></button><button class="ql-underline"></button><button class="ql-strike"></button>
    </span>
    <span class="ql-formats">
        <button class="ql-list" value="ordered"></button><button class="ql-list" value="bullet"></button><button class="ql-blockquote"></button>
    </span>
    <span class="ql-formats">
        <button class="ql-link"></button><button class="ql-image"></button><button class="ql-code-block"></button>
    </span>
    <span class="ql-formats"><button class="ql-clean"></button></span>
</template>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    <div class="admin-card p-6">
        <h2 class="font-semibold mb-1">Info Halaman Order</h2>
        <p class="text-xs text-slate-400 mb-4">Dropdown info (<code>&#63;</code>) di halaman Buat Order. Tambah sepuasnya.</p>
        <form method="post" class="space-y-4" id="infoForm">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_order_info">
            <div id="infoItems" class="space-y-3">
                <?php foreach ($orderInfos as $idx => $item): ?>
                <div class="border border-slate-200 rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-medium text-slate-500">Judul</label>
                        <button type="button" class="text-red-500 text-xs" onclick="this.closest('div.border').remove()">Hapus</button>
                    </div>
                    <input type="text" name="info_title[]" value="<?= e($item['title'] ?? '') ?>" class="w-full admin-input text-sm">
                    <label class="text-xs font-medium text-slate-500">Isi</label>
                    <div class="ql-init">
                        <div class="ql-tb"></div>
                        <div class="ql-ed"></div>
                        <textarea name="info_content[]" class="hidden"><?= e($item['content'] ?? '') ?></textarea>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if ($orderInfos === []): ?>
                <div class="border border-slate-200 rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-medium text-slate-500">Judul</label>
                        <button type="button" class="text-red-500 text-xs" onclick="this.closest('div.border').remove()">Hapus</button>
                    </div>
                    <input type="text" name="info_title[]" class="w-full admin-input text-sm">
                    <label class="text-xs font-medium text-slate-500">Isi</label>
                    <div class="ql-init">
                        <div class="ql-tb"></div>
                        <div class="ql-ed"></div>
                        <textarea name="info_content[]" class="hidden"></textarea>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <button type="button" onclick="addInfoItem()" class="text-sm text-primary underline">+ Tambah info</button>
            <div><button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan Info</button></div>
        </form>
    </div>

    <div class="admin-card p-6">
        <h2 class="font-semibold mb-1">Banner Dashboard</h2>
        <p class="text-xs text-slate-400 mb-4">Tampil di dashboard user. Kosongkan link bila tak perlu diklik.</p>
        <form method="post" class="space-y-4" id="bannerForm">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_banners">
            <div id="bannerItems" class="space-y-3">
                <?php foreach ($banners as $idx => $b): ?>
                <div class="border border-slate-200 rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-medium text-slate-500">URL Gambar</label>
                        <button type="button" class="text-red-500 text-xs" onclick="this.closest('div.border').remove()">Hapus</button>
                    </div>
                    <input type="text" name="banner_image[]" value="<?= e($b['image'] ?? '') ?>" placeholder="https://.../banner.jpg" class="w-full admin-input text-sm">
                    <label class="text-xs font-medium text-slate-500">Link (opsional)</label>
                    <input type="text" name="banner_link[]" value="<?= e($b['link'] ?? '') ?>" placeholder="https://... (kosong = tak diklik)" class="w-full admin-input text-sm">
                </div>
                <?php endforeach; ?>
                <?php if ($banners === []): ?>
                <div class="border border-slate-200 rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-medium text-slate-500">URL Gambar</label>
                        <button type="button" class="text-red-500 text-xs" onclick="this.closest('div.border').remove()">Hapus</button>
                    </div>
                    <input type="text" name="banner_image[]" placeholder="https://.../banner.jpg" class="w-full admin-input text-sm">
                    <label class="text-xs font-medium text-slate-500">Link (opsional)</label>
                    <input type="text" name="banner_link[]" class="w-full admin-input text-sm">
                </div>
                <?php endif; ?>
            </div>
            <button type="button" onclick="addBannerItem()" class="text-sm text-primary underline">+ Tambah banner</button>
            <div><button class="admin-btn-primary font-semibold" style="background:var(--primary)">Simpan Banner</button></div>
        </form>
    </div>

</div>
<script>
const QL_CSRF = <?= json_encode(Csrf::token()) ?>;

function initQuill(box) {
    var tb = box.querySelector('.ql-tb');
    tb.appendChild(document.getElementById('qlToolbarTpl').content.cloneNode(true));
    var ed = box.querySelector('.ql-ed');
    var ta = box.querySelector('textarea');
    var q = new Quill(ed, { theme: 'snow', modules: { toolbar: tb }, placeholder: 'Tulis isi info di sini...' });
    if (ta.value) {
        if (/<[a-z][\s\S]*>/i.test(ta.value)) q.clipboard.dangerouslyPasteHTML(ta.value);
        else q.setText(ta.value);
    }
    var form = box.closest('form');
    if (form) form.addEventListener('submit', function () { ta.value = q.getSemanticHTML(); });
    var imgBtn = tb.querySelector('.ql-image');
    if (imgBtn) imgBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var input = document.createElement('input');
        input.type = 'file'; input.accept = 'image/*';
        input.onchange = function () {
            var f = input.files && input.files[0];
            if (!f) return;
            var fd = new FormData();
            fd.append('file', f);
            fd.append('_token', QL_CSRF);
            var range = q.getSelection(true);
            imgBtn.classList.add('ql-loading');
            fetch('/admin/upload.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.url) q.insertEmbed(range ? range.index : q.getLength(), 'image', d.url);
                    else alert(d.error || 'Upload gagal.');
                })
                .catch(function () { alert('Upload gagal.'); })
                .finally(function () { imgBtn.classList.remove('ql-loading'); });
        };
        input.click();
    });
    return q;
}

function addInfoItem() {
    var d = document.createElement('div');
    d.className = 'border border-slate-200 rounded-lg p-3 space-y-2';
    d.innerHTML = '<div class="flex items-center justify-between">'
        + '<label class="text-xs font-medium text-slate-500">Judul</label>'
        + '<button type="button" class="text-red-500 text-xs" onclick="this.closest(\'div.border\').remove()">Hapus</button></div>'
        + '<input type="text" name="info_title[]" class="w-full admin-input text-sm">'
        + '<label class="text-xs font-medium text-slate-500">Isi</label>'
        + '<div class="ql-init"><div class="ql-tb"></div><div class="ql-ed"></div>'
        + '<textarea name="info_content[]" class="hidden"></textarea></div>';
    document.getElementById('infoItems').appendChild(d);
    initQuill(d.querySelector('.ql-init'));
}

document.querySelectorAll('#infoItems .ql-init').forEach(initQuill);

function addBannerItem() {
    const d = document.createElement('div');
    d.className = 'border border-slate-200 rounded-lg p-3 space-y-2';
    d.innerHTML = '<div class="flex items-center justify-between">'
        + '<label class="text-xs font-medium text-slate-500">URL Gambar</label>'
        + '<button type="button" class="text-red-500 text-xs" onclick="this.closest(\'div.border\').remove()">Hapus</button></div>'
        + '<input type="text" name="banner_image[]" placeholder="https://.../banner.jpg" class="w-full admin-input text-sm">'
        + '<label class="text-xs font-medium text-slate-500">Link (opsional)</label>'
        + '<input type="text" name="banner_link[]" class="w-full admin-input text-sm">';
    document.getElementById('bannerItems').appendChild(d);
}
</script>
<?php
admin_footer();