<?php

declare(strict_types=1);

function user_header(string $title = 'Dashboard', string $description = ''): void
{
    $primary = e((string) setting('primary_color', '#6879ef'));
    $siteName = e((string) setting('site_name', 'SMM Panel'));
    $seoTitle = e((string) setting('seo_title', $siteName));
    $siteLogo = (string) setting('site_logo', '');
    $siteFavicon = (string) setting('site_favicon', '');
    $flash = flashGet('success');
    $me = Auth::user();
    $current = $_SERVER['SCRIPT_NAME'] ?? '';

    $nav = [
        'Main' => [
            ['/user/index.php', 'Dashboard', 'home'],
            ['/user/order.php', 'Buat Order', 'plus'],
            ['/user/mass-order.php', 'Order Massal', 'zap'],
            ['/user/orders.php', 'Riwayat Order', 'package'],
        ],
        'Keuangan' => [
            ['/user/deposit.php', 'Deposit', 'wallet'],
            ['/user/deposits.php', 'Riwayat Deposit', 'receipt'],
            ['/user/mutations.php', 'Mutasi Saldo', 'refresh'],
            ['/user/affiliate.php', 'Afiliasi', 'award'],
            ['/user/reports.php', 'Laporan', 'chart'],
            ['/user/leaderboard.php', 'Leaderboard', 'trend'],
        ],
        'Pengaturan' => [
            ['/user/api-keys.php', 'API Keys', 'key'],
            ['/user/api-docs.php', 'Dokumentasi API', 'book'],
            ['/user/tickets.php', 'Tiket', 'message'],
            ['/user/profile.php', 'Profil', 'user'],
        ],
    ];

    $ticketUnread = 0;
    if (Auth::check()) {
        $ticketUnread = (int) Database::pdo()->query(
            'SELECT COALESCE(SUM(CASE WHEN tm.user_read = 0 THEN 1 ELSE 0 END), 0)
               FROM tickets t
               JOIN ticket_messages tm ON tm.ticket_id = t.id
              WHERE t.user_id = ' . (int) ($me['id'] ?? 0)
        )->fetchColumn();
    }

    // Halaman statis (SNK, Privasi, dll) + Blog
    $nav['Info'] = [['/blog.php', 'Blog', 'book']];
    $pages = Database::pdo()->query('SELECT title, slug FROM pages WHERE status = 1 ORDER BY sort ASC, id ASC')->fetchAll();
    foreach ($pages as $pg) {
        $nav['Info'][] = ['/page.php?slug=' . $pg['slug'], $pg['title'], 'filetext'];
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= e($title) ?> - <?= $siteName ?></title>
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
<meta name="apple-mobile-web-app-title" content="<?= $siteName ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>window.tailwind || document.write('<script src="/assets/vendor/tailwind.js"><\/script>')</script>
<script>
tailwind.config = { theme: { extend: {
    colors: { primary: '<?= $primary ?>', ink: '#13151a' },
    fontFamily: {
        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
        display: ['"Plus Jakarta Sans"', 'sans-serif'],
        mono: ['"JetBrains Mono"', 'monospace'],
    },
} } }
</script>
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<style>
:root { --primary: <?= $primary ?>; }
html { scroll-behavior: smooth; }
body { font-feature-settings: "ss01"; }

/* ---- Sidebar / mobile drawer: tahan banting, tidak bergantung class Tailwind ---- */
#sidebar { transform: translateX(-100%); transition: transform .22s ease; }
@media (min-width: 1024px) { #sidebar { transform: translateX(0); } body.nav-collapsed #sidebar { transform: translateX(-100%); } }
body.nav-open #sidebar { transform: translateX(0); }
#sidebarOverlay { display: none; opacity: 0; transition: opacity .2s ease; }
body.nav-open #sidebarOverlay { display: block; }
body.nav-open #sidebarOverlay.show { opacity: 1; }
@media (min-width: 1024px) { #sidebarOverlay { display: none !important; } }
#mainWrap { transition: padding-left .22s ease; }
@media (min-width: 1024px) { body.nav-collapsed #mainWrap { padding-left: 0; } }

/* ---- Form elements: styling global konsisten tanpa harus ubah tiap halaman ---- */
main input[type="text"], main input[type="search"], main input[type="email"], main input[type="password"],
main input[type="number"], main input[type="date"], main input[type="datetime-local"], main input[type="tel"],
main input[type="url"], main textarea, main select {
    border-color: #e5e7eb;
    border-radius: 0.65rem;
    transition: border-color .15s ease, box-shadow .15s ease;
    background-color: #fff;
}
main input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):focus,
main textarea:focus, main select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 16%, transparent);
}
main input[readonly], main input:disabled, main textarea:disabled { background-color: #f9fafb; color: #6b7280; }

/* ---- Tabel: scroll horizontal halus + isyarat bisa digeser di mobile ---- */
.table-scroll { overflow-x: auto !important; overflow-y: hidden; -webkit-overflow-scrolling: touch; scrollbar-width: thin; }
.table-scroll::-webkit-scrollbar { height: 6px; }
.table-scroll::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 999px; }
.table-scroll table { font-size: 0.8125rem; }
@media (min-width: 640px) { .table-scroll table { font-size: 0.875rem; } }

/* ---- Bottom nav mobile ---- */
#bottomNav { padding-bottom: env(safe-area-inset-bottom, 0); }
@media (min-width: 1024px) { #bottomNav { display: none; } }
body.has-bottom-nav main { padding-bottom: 6rem; }
@media (min-width: 1024px) { body.has-bottom-nav main { padding-bottom: 1.5rem; } }

/* ---- Tom Select re-skin: menyatu dengan tema ---- */
.ts-wrapper { font-family: "Plus Jakarta Sans", sans-serif; font-size: 0.875rem; }
.ts-wrapper.single .ts-control, .ts-wrapper.multi .ts-control {
    border: 1px solid #e5e7eb; border-radius: 0.65rem; padding: 0.55rem 0.75rem; min-height: 42px;
    background-color: #fff; box-shadow: none;
}
.ts-wrapper.single.focus .ts-control, .ts-wrapper.multi.focus .ts-control {
    border-color: var(--primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 16%, transparent);
}
.ts-dropdown {
    border: 1px solid #e5e7eb; border-radius: 0.75rem; overflow: hidden;
    box-shadow: 0 10px 30px rgba(17,24,39,.08); margin-top: 6px; font-family: "Plus Jakarta Sans", sans-serif;
}
.ts-dropdown .ts-dropdown-content { padding: 4px; max-height: 320px; }
.ts-dropdown [data-selectable], .ts-dropdown .optgroup-header { padding: 8px 10px; border-radius: 8px; }
.ts-dropdown .optgroup-header { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #9ca3af; font-weight: 700; background: transparent; margin-top: 2px; }
.ts-dropdown .option.active, .ts-dropdown [data-selectable].active { background: color-mix(in srgb, var(--primary) 10%, white); color: #111827; }
.ts-dropdown .no-results { padding: 14px 10px; color: #9ca3af; font-size: 13px; }
.ts-wrapper .ts-control input::placeholder { color: #9ca3af; }
.ts-wrapper.plugin-dropdown_input .dropdown-input { border-radius: 8px; margin: 4px; border-color: #e5e7eb; }

/* ---- Konten artikel ---- */
.article-content{line-height:1.7;color:#4b5563;font-size:.9rem}
.article-content>*+*{margin-top:.9em}
.article-content h1,.article-content h2,.article-content h3,.article-content h4{font-weight:700;color:#111827;line-height:1.3;margin-top:1.4em;margin-bottom:.4em}
.article-content h1{font-size:1.3rem}.article-content h2{font-size:1.15rem}.article-content h3{font-size:1.05rem}
.article-content a{color:var(--primary);text-decoration:underline}
.article-content ul,.article-content ol{padding-left:1.3rem}
.article-content ul{list-style:disc}.article-content ol{list-style:decimal}
.article-content blockquote{border-left:3px solid var(--primary);padding:.4rem .9rem;background:#f9fafb;border-radius:0 .5rem .5rem 0}
.article-content pre{background:#0f172a;color:#e2e8f0;padding:.9rem;border-radius:.65rem;overflow-x:auto;font-size:.78rem}
.article-content code{background:#f1f5f9;padding:.15em .4em;border-radius:.375rem;font-size:.875em}
.article-content pre code{background:transparent;padding:0;color:inherit}
.article-content img{max-width:100%;height:auto;border-radius:.75rem}
.article-content table{width:100%;border-collapse:collapse;font-size:.85rem}
.article-content table th,.article-content table td{border:1px solid #e5e7eb;padding:.45rem .6rem;text-align:left}
.article-content table th{background:#f9fafb}
</style>
</head>
<body class="bg-[#f6f7f9] text-ink font-sans antialiased min-h-screen has-bottom-nav">
<?php pwaInstallPrompt(); ?>
<div id="sidebarOverlay" class="fixed inset-0 bg-black/40 z-30"></div>
<aside id="sidebar" class="fixed inset-y-0 left-0 w-72 sm:w-64 bg-white border-r border-gray-200 z-40 flex flex-col">
    <div class="px-5 h-16 shrink-0 border-b border-gray-100 flex items-center justify-between">
        <a href="/" class="flex items-center gap-2 min-w-0 font-display font-extrabold text-base tracking-tight text-ink">
            <?php if ($siteLogo !== ''): ?>
                <img src="<?= e($siteLogo) ?>" alt="<?= $siteName ?>" class="h-8 w-auto max-w-[10rem] object-contain shrink-0">
            <?php else: ?>
                <span class="w-8 h-8 rounded-lg flex items-center justify-center text-white shrink-0" style="background:var(--primary)"><?= icon('receipt', 'w-4 h-4') ?></span>
                <span class="truncate"><?= $siteName ?></span>
            <?php endif; ?>
        </a>
        <button id="sidebarClose" class="lg:hidden w-8 h-8 -mr-1 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600 transition shrink-0" aria-label="Tutup menu"><?= icon('x', 'w-4.5 h-4.5') ?></button>
    </div>
    <nav class="flex-1 overflow-y-auto py-3 px-3 space-y-0.5 text-sm">
        <?php foreach ($nav as $groupLabel => $items): ?>
            <div class="text-[10.5px] uppercase tracking-wider text-gray-400 font-bold px-3 pt-4 pb-1.5 first:pt-1"><?= e($groupLabel) ?></div>
            <?php foreach ($items as $n):
                $url = $n[0];
                $label = $n[1];
                $icon = $n[2];
                $base = strtok($url, '?') ?: $url;
                $isActive = str_contains($current, $base);
                $active = $isActive ? 'text-ink font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-ink';
            ?>
                <a href="<?= $url ?>" class="relative flex items-center gap-3 pl-3.5 pr-3 py-2.5 sm:py-2 rounded-lg transition <?= $active ?>" style="<?= $isActive ? 'background:color-mix(in srgb, var(--primary) 9%, white)' : '' ?>">
                    <?php if ($isActive): ?><span class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-4 rounded-full" style="background:var(--primary)"></span><?php endif; ?>
                    <span class="text-base shrink-0" style="color:<?= $isActive ? 'var(--primary)' : '#9ca3af' ?>"><?= icon($icon, 'w-4.5 h-4.5') ?></span>
                    <span class="flex-1 truncate"><?= e($label) ?></span>
                    <?php if (str_contains($base, 'tickets.php') && $ticketUnread > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-bold text-white shrink-0" style="background:var(--primary)"><?= $ticketUnread ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="px-3.5 py-3.5 border-t border-gray-100 text-sm shrink-0">
        <div class="flex items-center gap-2.5 mb-2.5 px-1">
            <div class="w-9 h-9 rounded-full flex items-center justify-center text-white text-sm font-bold shrink-0" style="background:var(--primary)"><?= e(strtoupper(substr(userDisplayName($me), 0, 1))) ?></div>
            <div class="leading-tight min-w-0">
                <div class="font-semibold text-ink truncate"><?= e(userDisplayName($me)) ?></div>
                <div class="text-xs text-gray-400 truncate"><?= e($me['email'] ?? '') ?></div>
            </div>
        </div>
        <a href="/auth/logout.php" class="flex items-center gap-2.5 pl-3.5 pr-3 py-2 rounded-lg text-red-500 hover:bg-red-50 transition font-medium"><?= icon('logout', 'w-4 h-4') ?> Keluar</a>
    </div>
</aside>

<div id="mainWrap" class="lg:pl-64 flex flex-col min-h-screen">
    <header class="sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-gray-200 px-3 sm:px-4 py-2.5 flex items-center gap-2 sm:gap-3">
        <button id="sidebarToggle" class="w-9 h-9 shrink-0 flex items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 transition" aria-label="Buka/tutup menu"><?= icon('menu', 'w-5 h-5') ?></button>
        <h1 class="text-[15px] sm:text-lg font-bold flex-1 min-w-0 truncate"><?= e($title) ?></h1>
        <a href="/user/deposit.php" class="flex items-center gap-1.5 sm:gap-2 pl-2.5 sm:pl-3 pr-1.5 sm:pr-2 py-1.5 rounded-full ring-1 ring-gray-200 hover:ring-2 transition shrink-0" title="Isi saldo">
            <span class="text-[10px] sm:text-xs text-gray-400 hidden xs:inline sm:inline">Saldo</span>
            <span class="text-xs sm:text-sm font-bold font-mono whitespace-nowrap" style="color:var(--primary)"><?= e(money($me['balance'] ?? 0)) ?></span>
            <span class="w-5 h-5 rounded-full flex items-center justify-center text-white shrink-0" style="background:var(--primary)"><?= icon('plus', 'w-3 h-3') ?></span>
        </a>
    </header>
    <main class="flex-1 w-full max-w-5xl mx-auto px-3.5 sm:px-6 md:px-8 py-5 sm:py-6">
        <?php if ($flash): ?>
            <div class="mb-4 p-4 rounded-xl bg-green-50 text-green-800 text-sm ring-1 ring-green-100"><?= e(is_array($flash) ? implode(' ', $flash) : $flash) ?></div>
        <?php endif; ?>
<?php
}

function user_footer(): void
{
    $bottomNav = [
        ['/user/index.php', 'Beranda', 'home'],
        ['/user/orders.php', 'Order', 'package'],
        ['/user/order.php', 'Buat', 'plus'],
        ['/user/deposit.php', 'Deposit', 'wallet'],
        ['/user/profile.php', 'Akun', 'user'],
    ];
    $current = $_SERVER['SCRIPT_NAME'] ?? '';
    ?>
    </main>
    <footer class="border-t border-gray-200 py-4 px-4 text-center text-xs text-gray-400">
        &copy; <?= date('Y') ?> <?= e((string) setting('site_name', 'SMM Panel')) ?> - All rights reserved
    </footer>
</div>

<nav id="bottomNav" class="fixed bottom-0 inset-x-0 z-30 bg-white/95 backdrop-blur border-t border-gray-200 flex items-stretch">
    <?php foreach ($bottomNav as $n):
        $base = strtok($n[0], '?') ?: $n[0];
        $isActive = str_contains($current, $base);
        $isCentral = $n[2] === 'plus';
    ?>
    <a href="<?= $n[0] ?>" class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 text-[10.5px] font-medium transition <?= $isActive && !$isCentral ? '' : ($isCentral ? '' : 'text-gray-400') ?>" style="<?= $isActive && !$isCentral ? 'color:var(--primary)' : '' ?>">
        <?php if ($isCentral): ?>
            <span class="w-9 h-9 -mt-4 rounded-full flex items-center justify-center text-white shadow-lg ring-4 ring-white" style="background:var(--primary)"><?= icon($n[2], 'w-4.5 h-4.5') ?></span>
        <?php else: ?>
            <?= icon($n[2], 'w-5 h-5') ?>
        <?php endif; ?>
        <span class="<?= $isCentral ? 'mt-0' : '' ?>"><?= e($n[1]) ?></span>
    </a>
    <?php endforeach; ?>
</nav>

<script>
const sb = document.getElementById('sidebar');
const ov = document.getElementById('sidebarOverlay');
function setNav(open) {
    document.body.classList.toggle('nav-open', open);
    if (open) { requestAnimationFrame(() => ov.classList.add('show')); document.body.style.overflow = 'hidden'; }
    else { ov.classList.remove('show'); document.body.style.overflow = ''; }
}
document.getElementById('sidebarToggle').addEventListener('click', () => {
    if (window.innerWidth >= 1024) document.body.classList.toggle('nav-collapsed');
    else setNav(true);
});
document.getElementById('sidebarClose').addEventListener('click', () => setNav(false));
ov.addEventListener('click', () => setNav(false));
</script>
<script>
/* Ubah semua <select> jadi dropdown modern yang bisa dicari (mirip select2), kecuali yang ditandai data-plain */
document.addEventListener('DOMContentLoaded', function () {
    if (typeof TomSelect === 'undefined') return;
    document.querySelectorAll('main select:not([data-plain])').forEach(function (el) {
        try {
            new TomSelect(el, {
                copyClassesToDropdown: false,
                dropdownParent: 'body',
                controlInput: '<input type="search">',
                placeholder: el.getAttribute('data-placeholder') || 'Cari...',
                allowEmptyOption: true,
                maxOptions: null,
                render: {
                    no_results: function (data, escape) {
                        return '<div class="no-results">Tidak ditemukan untuk "' + escape(data.input) + '"</div>';
                    },
                },
            });
        } catch (e) { /* biarkan select native jika gagal init */ }
    });
});
</script>
<?php multiselectScript(); ?>
<?php tableSortScript(); ?>
</body>
</html>
<?php
}