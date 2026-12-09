<?php

declare(strict_types=1);

function admin_header(string $title = 'Admin'): void
{
    $siteName = e((string) setting('site_name', 'SMM Panel'));
    $primary = e((string) setting('primary_color', '#6879ef'));
    $siteLogo = (string) setting('site_logo', '');
    $siteFavicon = (string) setting('site_favicon', '');
    $ticketUnread = 0;
    if (Auth::check()) {
        $ticketUnread = (int) Database::pdo()->query(
            'SELECT COALESCE(SUM(CASE WHEN tm.admin_read = 0 THEN 1 ELSE 0 END), 0)
               FROM tickets t
               JOIN ticket_messages tm ON tm.ticket_id = t.id'
        )->fetchColumn();
    }
    $me = Auth::check() ? Auth::user() : null;
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= e($title) ?> - Admin <?= $siteName ?></title>
<?php if ($siteFavicon !== ''): ?>
<link rel="icon" href="<?= e($siteFavicon) ?>">
<link rel="apple-touch-icon" href="<?= e($siteFavicon) ?>">
<?php else: ?>
<link rel="icon" href="data:image/svg+xml,<?= e(rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="' . $primary . '"/><text x="32" y="44" font-family="Arial,sans-serif" font-size="34" font-weight="bold" fill="#fff" text-anchor="middle">' . e(strtoupper(mb_substr((string) $siteName, 0, 1))) . '</text></svg>')) ?>">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<?php endif; ?>
<!-- PWA -->
<link rel="manifest" href="/manifest">
<meta name="theme-color" content="<?= $primary ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Admin <?= $siteName ?>">
<script src="https://cdn.tailwindcss.com"></script>
<script>window.tailwind || document.write('<script src="/assets/vendor/tailwind.js"><\/script>')</script>
<script>tailwind.config = { theme: { extend: { colors: { primary: '<?= $primary ?>' } } } }</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --primary: <?= $primary ?>;
  --primary-ring: color-mix(in srgb, var(--primary) 20%, transparent);
  --primary-wash: color-mix(in srgb, var(--primary) 8%, white);
}
*{-webkit-tap-highlight-color:transparent}
html{-webkit-text-size-adjust:100%}
body{font-family:'Inter',ui-sans-serif,system-ui,sans-serif;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;font-size:13.5px}
::selection{background:var(--primary-ring)}
::-webkit-scrollbar{width:9px;height:8px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#d4d4d8;border-radius:99px;border:2px solid transparent;background-clip:content-box}
:focus-visible{outline:2px solid var(--primary);outline-offset:1px}

/* ---- sidebar ---- */
#adminSidebar{transform:translateX(-100%);transition:transform .2s ease, margin-left .2s ease}
@media (min-width:1024px){
  #adminSidebar{transform:translateX(0)}
  body.nav-collapsed #adminSidebar{margin-left:-16rem}
}
body.nav-open #adminSidebar{transform:translateX(0)}
#adminOverlay{display:none}
body.nav-open #adminOverlay{display:block}
@media (min-width:1024px){#adminOverlay{display:none!important}}
.nav-link{position:relative;transition:background-color .12s ease, color .12s ease}
.nav-link.is-active{background:var(--primary-wash);color:var(--primary);font-weight:600}
.nav-link.is-active::before{content:"";position:absolute;left:0;top:.375rem;bottom:.375rem;width:3px;border-radius:0 3px 3px 0;background:var(--primary)}
.nav-link:not(.is-active):hover{background:#f4f4f5}

/* ---- shared components ---- */
.admin-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;box-shadow:0 1px 2px 0 rgba(15,23,42,.05)}
.admin-card-hover{transition:box-shadow .15s ease, transform .15s ease}
.admin-card-hover:hover{box-shadow:0 10px 24px -8px rgba(15,23,42,.12);transform:translateY(-1px)}
.stat-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;box-shadow:0 1px 2px 0 rgba(15,23,42,.05);padding:1.25rem;transition:box-shadow .15s ease, transform .15s ease}
.stat-card:hover{box-shadow:0 10px 24px -8px rgba(15,23,42,.12);transform:translateY(-1px)}
.stat-icon{width:2rem;height:2rem;border-radius:9999px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.filter-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;box-shadow:0 1px 2px 0 rgba(15,23,42,.05);padding:1rem;margin-bottom:1.5rem}
.admin-input{width:100%;padding:.5rem .7rem;min-height:2.4rem;border:1px solid #d4d4d8;border-radius:.5rem;background:#fff;font-size:.8125rem;color:#18181b;transition:border-color .12s, box-shadow .12s}
.admin-input:hover{border-color:#a1a1aa}
.admin-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3.5px var(--primary-ring)}
textarea.admin-input{min-height:auto}
.admin-btn-primary{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;background:var(--primary);color:#fff;padding:.55rem 1rem;min-height:2.4rem;border-radius:.5rem;font-weight:600;font-size:.8125rem;line-height:1.1;transition:filter .12s, transform .05s;white-space:nowrap}
.admin-btn-primary:hover{filter:brightness(.93)}
.admin-btn-primary:active{transform:scale(.98)}
.admin-btn-ghost{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;background:#fff;border:1px solid #e4e4e7;color:#3f3f46;padding:.5rem .9rem;min-height:2.4rem;border-radius:.5rem;font-weight:500;font-size:.8125rem;transition:background-color .12s, border-color .12s}
.admin-btn-ghost:hover{background:#fafafa;border-color:#d4d4d8}
.admin-btn-danger{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;padding:.5rem .9rem;min-height:2.4rem;border-radius:.5rem;font-weight:600;font-size:.8125rem;transition:background-color .12s, border-color .12s;white-space:nowrap}
.admin-btn-danger:hover{background:#fee2e2;border-color:#fca5a5}
.admin-badge{display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:9999px;font-size:.6875rem;font-weight:700;line-height:1.4;border:1px solid transparent;white-space:nowrap}
.admin-badge-green{background:#ecfdf5;color:#047857;border-color:#a7f3d0}
.admin-badge-red{background:#fef2f2;color:#b91c1c;border-color:#fecaca}
.admin-badge-amber{background:#fffbeb;color:#b45309;border-color:#fde68a}
.admin-badge-blue{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
.admin-badge-slate{background:#f8fafc;color:#475569;border-color:#e2e8f0}

/* ---- tables ---- */
.table-scroll{-webkit-overflow-scrolling:touch}
.table-scroll table thead th{position:sticky;top:0;background:#f8fafc;z-index:1;font-size:.6875rem;text-transform:uppercase;letter-spacing:.03em;color:#94a3b8;font-weight:600;border-bottom:1px solid #e2e8f0}
.table-scroll table tbody tr{transition:background-color .1s}
.table-scroll table tbody tr:hover{background:#f8fafc}
.table-scroll table tbody tr:last-child td{border-bottom:0}
.table-scroll table td, .table-scroll table th{padding-top:.65rem;padding-bottom:.65rem}
.table-scroll table tbody tr{box-shadow:inset 0 -1px 0 #f1f5f9}
.table-scroll table tbody tr:hover{box-shadow:inset 0 -1px 0 #f1f5f9}

/* ---- topbar ---- */
#adminTopbar{position:sticky;top:0;z-index:20;backdrop-filter:blur(8px);background:rgba(255,255,255,.88)}
#adminToggle{width:2.35rem;height:2.35rem;display:inline-flex;align-items:center;justify-content:center;border-radius:.5rem;transition:background-color .12s}
#adminToggle:hover{background:#f4f4f5}
#adminClose{width:2rem;height:2rem;display:inline-flex;align-items:center;justify-content:center;border-radius:.4rem}
#adminClose:hover{background:#f4f4f5}

@supports (padding: max(0px)){
  #adminSidebar{padding-bottom:env(safe-area-inset-bottom)}
  main{padding-bottom:max(1.5rem, env(safe-area-inset-bottom))}
}
</style>
</head>
<body class="bg-[#f7f7f8] text-zinc-800">
<?php pwaInstallPrompt(); ?>
<div id="adminOverlay" class="fixed inset-0 bg-zinc-900/30 backdrop-blur-[1px] z-30"></div>
<div class="flex min-h-screen">
    <aside id="adminSidebar" class="fixed lg:static inset-y-0 left-0 w-60 bg-white border-r border-zinc-200 shrink-0 flex flex-col z-40">
        <div class="px-4 h-14 shrink-0 flex items-center gap-2.5 border-b border-zinc-100">
            <?php if ($siteLogo !== ''): ?>
                <img src="<?= e($siteLogo) ?>" alt="<?= $siteName ?>" class="h-8 w-auto max-w-[8rem] object-contain shrink-0">
            <?php else: ?>
                <div class="w-7 h-7 rounded-lg flex items-center justify-center text-white text-xs font-bold shrink-0" style="background:var(--primary)"><?= e(strtoupper(substr($siteName, 0, 2))) ?></div>
            <?php endif; ?>
            <div class="min-w-0 flex-1">
                <div class="text-[13.5px] font-semibold leading-tight truncate text-zinc-900"><?= $siteName ?></div>
                <div class="text-[11px] text-zinc-400 leading-tight">Admin panel</div>
            </div>
            <button id="adminClose" class="lg:hidden text-zinc-400 shrink-0 w-7 h-7 rounded-lg hover:bg-zinc-100 flex items-center justify-center" aria-label="Tutup menu">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>
        <nav class="flex-1 overflow-y-auto text-[13.5px] px-2.5 py-3 space-y-0.5">
            <?php
            $menus = [
                'Utama' => [
                    ['/admin/index.php' => ['Dasbor', 'activity']],
                ],
                'Pengguna' => [
                    ['/admin/users.php' => ['Pengguna', 'user']],
                    ['/admin/groups.php' => ['Grup Pengguna', 'users']],
                    ['/admin/affiliates.php' => ['Afiliasi', 'award']],
                ],
                'Layanan' => [
                    ['/admin/services.php' => ['Layanan', 'layers']],
                    ['/admin/categories.php' => ['Kategori', 'folder']],
                    ['/admin/providers.php' => ['Providers', 'server']],
                    ['/admin/custom-prices.php' => ['Harga Khusus', 'tag']],
                ],
                'Transaksi' => [
                    ['/admin/orders.php' => ['Pesanan', 'cart']],
                    ['/admin/refills.php' => ['Refill', 'refresh']],
                    ['/admin/deposits.php' => ['Deposit', 'wallet']],
                    ['/admin/payment-methods.php' => ['Metode Pembayaran', 'card']],
                    ['/admin/payment-gateways.php' => ['Payment Gateway', 'key']],
                ],
                'Keuangan' => [
                    ['/admin/accounting.php' => ['Akuntansi', 'calc']],
                    ['/admin/mutations.php' => ['Mutasi Saldo', 'coins']],
                    ['/admin/leaderboard.php' => ['Leaderboard', 'trend']],
                ],
                'Konten' => [
                    ['/admin/posts.php' => ['Blog & Berita', 'edit']],
                    ['/admin/pages.php' => ['Halaman', 'filetext']],
                    ['/admin/content-blocks.php' => ['Info & Banner', 'layers']],
                ],
                'Sistem' => [
                    ['/admin/tickets.php' => ['Tiket', 'message']],
                    ['/admin/logs.php' => ['Log Aktivitas', 'file']],
                    ['/admin/api-keys.php' => ['API Keys', 'key']],
                    ['/admin/sitemap.php' => ['Sitemap', 'sitemap']],
                    ['/admin/settings.php' => ['Konfigurasi', 'settings']],
                    ['/admin/cron.php' => ['Cron Jobs', 'calendar']],
                ],
            ];
            $current = $_SERVER['SCRIPT_NAME'] ?? '';
            foreach ($menus as $groupLabel => $items):
                if ($groupLabel !== 'Utama'): ?>
                    <div class="text-[10.5px] uppercase tracking-wider text-zinc-400 font-semibold px-2.5 pt-4 pb-1.5"><?= e($groupLabel) ?></div>
                <?php endif;
                foreach ($items as $m):
                    $url = array_key_first($m);
                    [$label, $ic] = $m[$url];
                    $isActive = str_contains($current, $url);
                ?>
                    <a href="<?= $url ?>" class="nav-link <?= $isActive ? 'is-active' : 'text-zinc-600' ?> flex items-center gap-2.5 pl-2.5 pr-2 py-2 rounded-lg">
                        <span class="shrink-0" style="color:<?= $isActive ? 'var(--primary)' : '#a1a1aa' ?>"><?= icon($ic, 'w-[17px] h-[17px]') ?></span>
                        <span class="flex-1 truncate"><?= e($label) ?></span>
                        <?php if (str_contains($url, 'tickets.php') && $ticketUnread > 0): ?>
                            <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-bold text-white shrink-0" style="background:var(--primary)"><?= $ticketUnread ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach;
            endforeach; ?>
        </nav>
        <a href="/auth/logout.php" class="flex items-center gap-2.5 px-4 py-3 border-t border-zinc-100 text-[13px] text-zinc-500 hover:text-red-600 hover:bg-red-50 shrink-0">
            <?= icon('logout', 'w-4 h-4') ?> Keluar
        </a>
    </aside>
    <main class="flex-1 min-w-0 flex flex-col">
        <div id="adminTopbar" class="border-b border-zinc-200 px-4 md:px-6">
            <div class="h-14 flex items-center gap-3">
                <button id="adminToggle" class="lg:hidden text-zinc-600 shrink-0" aria-label="Buka/tutup menu">
                    <?= icon('menu', 'w-[18px] h-[18px]') ?>
                </button>
                <button id="adminToggleDesktop" class="hidden lg:inline-flex text-zinc-400 hover:text-zinc-600 shrink-0" aria-label="Ciutkan menu">
                    <?= icon('menu', 'w-[18px] h-[18px]') ?>
                </button>
                <h1 class="text-[15px] font-semibold text-zinc-900 truncate flex-1"><?= e($title) ?></h1>
                <?php if ($me): ?>
                <div class="hidden sm:flex items-center gap-2 text-[13px] text-zinc-500 shrink-0">
                    <span class="w-7 h-7 rounded-full bg-zinc-100 text-zinc-600 flex items-center justify-center text-[11px] font-bold shrink-0"><?= e(strtoupper(substr((string) ($me['username'] ?? $me['name'] ?? 'A'), 0, 1))) ?></span>
                    <span class="truncate max-w-[10rem]"><?= e($me['username'] ?? $me['name'] ?? 'Admin') ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="p-4 md:p-6 max-w-[1500px] w-full mx-auto flex-1">
        <?php $f = flashGet('success'); if ($f): ?>
            <div class="mb-5 px-4 py-3 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-[13px] flex items-start gap-2">
                <?= icon('check', 'w-4 h-4 mt-0.5 shrink-0') ?>
                <span><?= e(is_array($f) ? implode(' ', $f) : $f) ?></span>
            </div>
        <?php endif; ?>
<?php
}

function admin_footer(): void
{
    ?>
        </div>
    </main>
</div>
<script>
const sb = document.getElementById('adminSidebar');
function setNav(open) { document.body.classList.toggle('nav-open', open); }
document.getElementById('adminToggle').addEventListener('click', () => setNav(true));
document.getElementById('adminToggleDesktop').addEventListener('click', () => {
    document.body.classList.toggle('nav-collapsed');
});
document.getElementById('adminClose').addEventListener('click', () => setNav(false));
document.getElementById('adminOverlay').addEventListener('click', () => setNav(false));
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setNav(false); });
</script>
<?php multiselectScript(); ?>
<?php tableSortScript(); ?>
</body>
</html>
<?php
}

/**
 * Editor WYSIWYG (Quill 2) untuk konten blog/halaman.
 * Menghasilkan toolbar + editor + textarea tersembunyi bernama $name yang
 * tersinkron otomatis saat form dikirim. Gambar di-upload ke admin/upload.php.
 */
function adminRichAssets(): void
{
    static $assetsLoaded = false;
    if ($assetsLoaded) {
        return;
    }
    $assetsLoaded = true; ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.snow.css">
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.js"></script>
    <style>
    .ql-toolbar{background:#fff;border:1px solid #e4e4e7;border-radius:.65rem .65rem 0 0;font-family:'Inter',ui-sans-serif,system-ui,sans-serif}
    .ql-container{border:1px solid #e4e4e7;border-top:0;border-radius:0 0 .65rem .65rem;background:#fff;font-family:'Inter',ui-sans-serif,system-ui,sans-serif;font-size:.875rem;color:#18181b}
    .ql-editor{min-height:260px;line-height:1.75}
    .ql-editor p,.ql-editor ol,.ql-editor ul,.ql-editor pre,.ql-editor blockquote{margin-bottom:.5em}
    .ql-editor p:last-child,.ql-editor ol:last-child,.ql-editor ul:last-child{margin-bottom:0}
    .ql-snow .ql-picker.ql-header .ql-picker-label::before,.ql-snow .ql-picker.ql-header .ql-picker-item::before{content:'Normal';font-size:.8125rem}
    .ql-snow .ql-picker.ql-header .ql-picker-label[data-value="1"]::before,.ql-snow .ql-picker.ql-header .ql-picker-item[data-value="1"]::before{content:'Heading 1'}
    .ql-snow .ql-picker.ql-header .ql-picker-label[data-value="2"]::before,.ql-snow .ql-picker.ql-header .ql-picker-item[data-value="2"]::before{content:'Heading 2'}
    .ql-snow .ql-picker.ql-header .ql-picker-label[data-value="3"]::before,.ql-snow .ql-picker.ql-header .ql-picker-item[data-value="3"]::before{content:'Heading 3'}
    .ql-editor img{max-width:100%;border-radius:.5rem}
    .ql-toolbar button.ql-loading{opacity:.6}
    </style>
    <?php
}

/**
 * Rich text editor (Quill) untuk form admin. Menghasilkan toolbar + editor +
 * textarea tersembunyi bernama $name yang tersinkron otomatis saat form dikirim.
 * Gambar di-upload ke admin/upload.php.
 */
function adminRichEditor(string $name, string $content, string $id = 'editor'): void
{
    adminRichAssets();
    $instance = $id . '-' . substr((string) random_int(0, 999999), 0, 5);
    ?>
    <div class="admin-rich-editor">
        <div id="tb-<?= e($instance) ?>">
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
        </div>
        <div id="ed-<?= e($instance) ?>"></div>
        <textarea name="<?= e($name) ?>" id="ta-<?= e($instance) ?>" class="hidden"><?= e($content) ?></textarea>
    </div>
    <script>
    (function () {
        var ed = new Quill('#ed-<?= e($instance) ?>', {
            theme: 'snow',
            modules: { toolbar: '#tb-<?= e($instance) ?>' },
            placeholder: 'Tulis konten di sini...'
        });
        var ta = document.getElementById('ta-<?= e($instance) ?>');
        if (ta.value) ed.clipboard.dangerouslyPasteHTML(ta.value);
        function sync() {
            ta.value = ed.getSemanticHTML();
        }
        var container = document.getElementById('ed-<?= e($instance) ?>');
        var form = container.closest('form');
        if (form) form.addEventListener('submit', sync);
        var tb = document.getElementById('tb-<?= e($instance) ?>');
        var csrf = <?= json_encode(Csrf::token()) ?>;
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
                fd.append('_token', csrf);
                var range = ed.getSelection(true);
                imgBtn.classList.add('ql-loading');
                fetch('/admin/upload.php', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.url) ed.insertEmbed(range ? range.index : ed.getLength(), 'image', d.url);
                        else alert(d.error || 'Upload gagal.');
                    })
                    .catch(function () { alert('Upload gagal.'); })
                    .finally(function () { imgBtn.classList.remove('ql-loading'); });
            };
            input.click();
        });
    })();
    </script>
    <?php
}
