<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    foreach ($_POST['settings'] ?? [] as $key => $value) {
        $key = trim((string) $key);
        if ($key === '') continue;
        $stmt = $pdo->prepare('SELECT id FROM site_settings WHERE skey = :k');
        $stmt->execute([':k' => $key]);
        if ($stmt->fetch()) {
            $pdo->prepare('UPDATE site_settings SET svalue = :v WHERE skey = :k')
                ->execute([':v' => is_array($value) ? implode(',', $value) : (string) $value, ':k' => $key]);
        } else {
            $pdo->prepare('INSERT INTO site_settings (skey, svalue) VALUES (:k, :v)')
                ->execute([':k' => $key, ':v' => is_array($value) ? implode(',', $value) : (string) $value]);
        }
    }
    logAdmin((int) $me['id'], 'update settings');
    flash('success', 'Konfigurasi disimpan.');
    redirect('/admin/settings.php');
}

$stmt = $pdo->query('SELECT * FROM site_settings');
$settings = [];
foreach ($stmt->fetchAll() as $row) {
    $settings[$row['skey']] = $row['svalue'];
}

$groups = [
    'general' => [
        'label' => 'Umum',
        'icon' => 'settings',
        'desc' => 'Identitas & pengaturan dasar situs.',
        'fields' => [
            'site_name' => ['Nama Situs', 'text', null, 'Nama yang tampil di judul, logo & footer.'],
            'app_url' => ['URL Aplikasi', 'text', null, 'Gunakan URL publik, tanpa trailing slash.'],
            'currency' => ['Kode Mata Uang', 'text', null, 'Contoh: IDR, USD.'],
            'default_margin' => ['Default Margin % (sync service)', 'number', null, 'Margin otomatis saat sinkronisasi layanan.'],
        ],
    ],
    'appearance' => [
        'label' => 'Tampilan',
        'icon' => 'eye',
        'desc' => 'Logo, favicon, warna tema & gambar sharing.',
        'fields' => [
            'site_logo' => ['Logo Situs', 'image', null, 'Logo yang tampil di header, sidebar admin & footer. Disarankan PNG/WebP transparan.'],
            'site_favicon' => ['Favicon', 'image', null, 'Ikon tab browser. Disarankan PNG 32x32 atau ICO.'],
            'primary_color' => ['Warna Utama', 'color', null, 'Warna tombol, link & aksen.'],
            'secondary_color' => ['Warna Sekunder', 'color', null, 'Warna pendukung.'],
            'og_image' => ['OG/Twitter Image URL (1200x630)', 'text', null, 'Gambar thumbnail saat halaman dibagikan.'],
        ],
    ],
    'landing' => [
        'label' => 'Landing Page',
        'icon' => 'zap',
        'desc' => 'Teks hero halaman depan & footer.',
        'fields' => [
            'hero_badge' => ['Hero Badge (label kecil di landing)', 'text'],
            'hero_title' => ['Hero Title (judul utama landing)', 'text'],
            'hero_tagline' => ['Hero Tagline (paragraf di bawah judul)', 'textarea'],
            'hero_btn_text' => ['Hero Tombol Utama', 'text'],
            'footer_about' => ['Teks About di Footer', 'textarea'],
        ],
    ],
    'seo' => [
        'label' => 'SEO',
        'icon' => 'chart',
        'desc' => 'Meta untuk mesin pencari.',
        'fields' => [
            'seo_title' => ['SEO Title', 'text'],
            'seo_desc' => ['SEO Description', 'textarea', null, 'Ringkasan yang tampil di hasil pencarian.'],
            'meta_keywords' => ['SEO Keywords (pisah koma)', 'text'],
        ],
    ],
    'contact' => [
        'label' => 'Kontak & Sosial',
        'icon' => 'users',
        'desc' => 'Informasi kontak & media sosial.',
        'fields' => [
            'contact_email' => ['Email Kontak', 'text'],
            'contact_phone' => ['Telepon', 'text'],
            'contact_whatsapp' => ['WhatsApp (contoh: 6281234567890)', 'text'],
            'contact_address' => ['Alamat', 'text'],
            'social_instagram' => ['Instagram URL', 'text'],
            'social_facebook' => ['Facebook URL', 'text'],
            'social_twitter' => ['Twitter/X URL', 'text'],
            'social_telegram' => ['Telegram URL', 'text'],
            'social_youtube' => ['YouTube URL', 'text'],
            'maps_embed' => ['Google Maps Embed URL', 'text'],
        ],
    ],
    'system' => [
        'label' => 'Sistem',
        'icon' => 'server',
        'desc' => 'Mode, API & keamanan akses.',
        'fields' => [
            'api_enabled' => ['API Enabled', 'select', ['1' => 'Enable', '0' => 'Disable']],
            'maintenance' => ['Maintenance Mode', 'select', ['0' => 'Off', '1' => 'On']],
            'maintenance_ip' => ['Maintenance Bypass IP', 'text'],
            'debug_reset_url' => ['Tampilkan link reset di page (demo)', 'select', ['1' => 'Ya', '0' => 'Tidak']],
            'cron_key' => ['Cron Key (opsional, untuk akses cron via HTTP)', 'text'],
        ],
    ],
    'mail' => [
        'label' => 'Email / SMTP',
        'icon' => 'send',
        'desc' => 'Pengiriman email (reset password, notifikasi).',
        'fields' => [
            'mail_host' => ['SMTP Host', 'text', null, 'Contoh: smtp.gmail.com'],
            'mail_port' => ['SMTP Port', 'number', null, '587 (TLS) atau 465 (SSL).'],
            'mail_encryption' => ['Enkripsi', 'select', ['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'Tanpa enkripsi']],
            'mail_username' => ['SMTP Username', 'text', null, 'Biasanya email pengirim.'],
            'mail_password' => ['SMTP Password / App Password', 'password', null, 'Gunakan app password untuk Gmail.'],
            'mail_from' => ['From Email', 'text', null, 'Alamat pengirim. Kosongkan untuk memakai username.'],
            'mail_from_name' => ['From Name', 'text', null, 'Nama pengirim, contoh: SMM Panel.'],
        ],
    ],
    'affiliate' => [
        'label' => 'Afiliasi',
        'icon' => 'award',
        'desc' => 'Komisi & pencairan referral.',
        'fields' => [
            'affiliate_commission_percent' => ['Komisi Afiliasi %', 'number'],
            'affiliate_min_withdrawal' => ['Minimum Pencairan Komisi (IDR)', 'number'],
        ],
    ],
];

$groupNames = array_keys($groups);

admin_header('Konfigurasi');
?>
<div class="max-w-4xl">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <p class="text-sm text-slate-500">Kelola pengaturan situs berdasarkan kategori. Perubahan tersimpan otomatis saat menekan <strong>Simpan</strong>.</p>
        <a href="/admin/logs.php" class="text-sm text-primary underline">Lihat log</a>
    </div>

    <form method="post" class="space-y-6">
        <?= Csrf::field() ?>

        <div class="sticky top-16 z-10 -mx-4 px-4 py-3 bg-slate-50/95 backdrop-blur border-b border-slate-200">
            <div class="flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Kategori konfigurasi">
                <?php foreach ($groupNames as $idx => $g):
                    $active = $idx === 0; ?>
                    <button type="button" role="tab" data-tab="<?= e($g) ?>"
                        class="cfg-tab flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition <?= $active ? 'text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' ?>"
                        style="<?= $active ? 'background:var(--primary)' : '' ?>">
                        <?= icon($groups[$g]['icon'], 'w-4 h-4') ?> <?= e($groups[$g]['label']) ?>
                        <span class="text-[10px] opacity-70"><?= count($groups[$g]['fields']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <?php foreach ($groupNames as $idx => $g): ?>
        <section id="cfg-<?= e($g) ?>" class="cfg-panel <?= $idx === 0 ? '' : 'hidden' ?> admin-card overflow-hidden">
            <div class="px-6 pt-6 pb-4 border-b border-slate-100">
                <h2 class="font-semibold text-base flex items-center gap-2">
                    <span class="p-2 rounded-lg text-white" style="background:var(--primary)"><?= icon($groups[$g]['icon'], 'w-4 h-4') ?></span>
                    <?= e($groups[$g]['label']) ?>
                </h2>
                <p class="text-sm text-slate-500 mt-1.5"><?= e($groups[$g]['desc']) ?></p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5 p-6">
                <?php foreach ($groups[$g]['fields'] as $key => $field):
                    $label = $field[0];
                    $type = $field[1];
                    $options = $field[2] ?? null;
                    $hint = $field[3] ?? null;
                    $isFull = $type === 'textarea' || $type === 'color' || $type === 'image'; ?>
                    <div class="<?= $isFull ? 'md:col-span-2' : '' ?>">
                        <label class="block text-sm font-medium mb-1">
                            <?= e($label) ?>
                            <span class="text-[10px] text-slate-400 font-mono ml-1"><?= e($key) ?></span>
                        </label>
                        <?php if ($type === 'select'): ?>
                            <select name="settings[<?= e($key) ?>]" class="w-full admin-input">
                                <?php foreach ($options as $val => $str): ?>
                                    <option value="<?= $val ?>" <?= (string) ($settings[$key] ?? '') === (string) $val ? 'selected' : '' ?>><?= e($str) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'color'): ?>
                            <div class="flex items-center gap-3">
                                <input type="color" name="settings[<?= e($key) ?>]" value="<?= e($settings[$key] ?? '#6879ef') ?>" class="h-10 w-16 rounded-lg border cursor-pointer">
                                <input type="text" value="<?= e($settings[$key] ?? '#6879ef') ?>" class="cfg-color-hex w-28 admin-input font-mono text-sm">
                            </div>
                        <?php elseif ($type === 'image'): ?>
                            <div class="flex items-start gap-3">
                                <div class="cfg-preview w-16 h-16 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0">
                                    <?php if (($settings[$key] ?? '') !== ''): ?>
                                        <img src="<?= e($settings[$key]) ?>" class="max-w-full max-h-full object-contain" alt="">
                                    <?php else: ?>
                                        <span class="text-slate-300"><?= icon('image', 'w-6 h-6') ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 space-y-2">
                                    <input type="text" name="settings[<?= e($key) ?>]" value="<?= e($settings[$key] ?? '') ?>" placeholder="https://.../logo.png atau /assets/uploads/..." class="w-full admin-input font-mono text-sm">
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" class="cfg-upload admin-btn-ghost text-xs" data-field="settings[<?= e($key) ?>]">
                                            <?= icon('upload', 'w-3.5 h-3.5') ?> <span>Upload Gambar</span>
                                        </button>
                                        <button type="button" class="cfg-clear admin-btn-ghost text-xs text-red-500" data-field="settings[<?= e($key) ?>]" <?= (($settings[$key] ?? '') === '') ? 'hidden' : '' ?>>
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($type === 'textarea'): ?>
                            <textarea name="settings[<?= e($key) ?>]" rows="3" class="w-full admin-input"><?= e((string) ($settings[$key] ?? '')) ?></textarea>
                        <?php else: ?>
                            <input type="<?= $type ?>" name="settings[<?= e($key) ?>]" value="<?= e($settings[$key] ?? '') ?>" class="w-full admin-input">
                        <?php endif; ?>
                        <?php if ($hint !== null): ?>
                            <p class="text-xs text-slate-400 mt-1"><?= e($hint) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endforeach; ?>

        <div class="sticky bottom-4 z-20 flex items-center justify-end gap-3 bg-white/95 backdrop-blur ring-1 ring-slate-200 rounded-xl px-5 py-3 shadow-sm">
            <span class="text-xs text-slate-400 mr-auto">Semua kategori tersimpan dalam satu langkah.</span>
            <button class="admin-btn-primary font-semibold text-sm" style="background:var(--primary)">Simpan Konfigurasi</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const tabs = document.querySelectorAll('.cfg-tab');
    const panels = document.querySelectorAll('.cfg-panel');

    function showTab(name) {
        tabs.forEach(t => {
            const on = t.dataset.tab === name;
            t.style.background = on ? 'var(--primary)' : '';
            t.classList.toggle('text-white', on);
            t.classList.toggle('shadow-sm', on);
            t.classList.toggle('bg-white', !on);
            t.classList.toggle('ring-1', !on);
            t.classList.toggle('ring-slate-200', !on);
            t.classList.toggle('text-slate-600', !on);
            t.classList.toggle('hover:bg-slate-50', !on);
        });
        panels.forEach(p => p.classList.toggle('hidden', p.id !== 'cfg-' + name));
    }

    tabs.forEach(t => t.addEventListener('click', () => showTab(t.dataset.tab)));

    document.querySelectorAll('.cfg-color-hex').forEach(input => {
        input.addEventListener('input', () => {
            const c = input.previousElementSibling;
            if (c && c.type === 'color' && /^#[0-9a-fA-F]{6}$/.test(input.value)) c.value = input.value;
        });
    });

    // Upload gambar (logo/favicon) via admin/upload.php
    const csrfToken = () => (document.querySelector('input[name="_token"]') || {}).value || '';

    function cfgPreviewBox(btn) {
        return btn.closest('div.space-y-2').querySelector('.cfg-preview');
    }
    function cfgSetPreview(box, url) {
        box.innerHTML = url
            ? '<img src="' + url.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '" class="max-w-full max-h-full object-contain" alt="">'
            : '<span class="text-slate-300">' + (window.svgIconImage || '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><use href="/assets/icons.svg#i-image"></use></svg>') + '</span>';
    }

    document.querySelectorAll('.cfg-upload').forEach(btn => {
        btn.addEventListener('click', () => {
            const field = btn.dataset.field;
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';
            input.onchange = () => {
                const f = input.files && input.files[0];
                if (!f) return;
                const fd = new FormData();
                fd.append('file', f);
                fd.append('_token', csrfToken());
                const label = btn.querySelector('span');
                const old = label ? label.textContent : '';
                if (label) label.textContent = 'Mengunggah...';
                btn.disabled = true;
                fetch('/admin/upload.php', { method: 'POST', body: fd })
                    .then(r => r.json().then(d => ({ ok: r.ok, d })))
                    .then(({ d }) => {
                        const urlInput = document.querySelector('input[name="' + field + '"]');
                        if (d.url && urlInput) {
                            urlInput.value = d.url;
                            cfgSetPreview(cfgPreviewBox(btn), d.url);
                            const clearBtn = btn.parentElement.querySelector('.cfg-clear');
                            if (clearBtn) clearBtn.hidden = false;
                        } else {
                            alert(d.error || 'Upload gagal.');
                        }
                    })
                    .catch(() => alert('Upload gagal. Periksa koneksi.'))
                    .finally(() => {
                        btn.disabled = false;
                        if (label) label.textContent = old;
                    });
            };
            input.click();
        });
    });

    document.querySelectorAll('.cfg-clear').forEach(btn => {
        btn.addEventListener('click', () => {
            const field = btn.dataset.field;
            const urlInput = document.querySelector('input[name="' + field + '"]');
            if (urlInput) urlInput.value = '';
            cfgSetPreview(cfgPreviewBox(btn), '');
            btn.hidden = true;
        });
    });
});
</script>
<?php
admin_footer();
