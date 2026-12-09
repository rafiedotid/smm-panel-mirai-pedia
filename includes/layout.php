<?php

declare(strict_types=1);

function site_header(string $title = 'SMM Panel', string $description = '', string $canonical = '', array $og = []): void
{
    $primary = e((string) setting('primary_color', '#6879ef'));
    $siteName = e((string) setting('site_name', 'SMM Panel'));
    $seoTitle = e((string) setting('seo_title', $siteName));
    $flash = flashGet('success');
    $seoDesc = $description !== '' ? $description : (string) setting('seo_desc', '');
    $baseUrl = rtrim((string) setting('app_url', ''), '/');
    $canonicalUrl = $canonical !== '' ? $canonical : ($baseUrl !== '' ? $baseUrl . ($_SERVER['REQUEST_URI'] ?? '/') : ($_SERVER['REQUEST_URI'] ?? '/'));
    $ogTitle = $og['title'] ?? ($title !== $siteName ? $title . ' - ' . $siteName : $siteName);
    $ogDesc = $og['description'] ?? $seoDesc;
    $ogType = $og['type'] ?? 'website';
    $ogImage = $og['image'] ?? '';
    $ogUrl = $og['url'] ?? $canonicalUrl;
    $keywords = (string) setting('meta_keywords', '');
    $ogImage = $ogImage !== '' ? $ogImage : (string) setting('og_image', '');
    $siteLogo = (string) setting('site_logo', '');
    $siteFavicon = (string) setting('site_favicon', '');
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $title !== $siteName ? e($title) . ' - ' . $siteName : $seoTitle ?></title>
<meta name="description" content="<?= e($seoDesc) ?>">
<?php if ($keywords !== ''): ?><meta name="keywords" content="<?= e($keywords) ?>"><?php endif; ?>
<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">
<meta name="googlebot" content="index, follow">
<meta name="language" content="id">
<link rel="canonical" href="<?= e($canonicalUrl) ?>">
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
<?php if ($ogType === 'article'): ?><meta property="article:published_time" content="<?= e($og['published_time'] ?? date('c')) ?>"><?php endif; ?>
<meta property="og:title" content="<?= e($ogTitle) ?>">
<meta property="og:description" content="<?= e($ogDesc) ?>">
<meta property="og:type" content="<?= e($ogType) ?>">
<meta property="og:url" content="<?= e($ogUrl) ?>">
<meta property="og:site_name" content="<?= $siteName ?>">
<meta property="og:locale" content="id_ID">
<?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= e($ogImage) ?>"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($ogTitle) ?>">
<meta name="twitter:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage !== ''): ?><meta name="twitter:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => $siteName,
    'url' => $baseUrl !== '' ? $baseUrl : ($_SERVER['REQUEST_URI'] ?? '/'),
    'description' => $seoDesc,
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => ($baseUrl !== '' ? $baseUrl : '') . '/services.php?search={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
</script>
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
<style>
:root { --primary: <?= $primary ?>; }
html { scroll-behavior: smooth; }
body { font-feature-settings: "ss01"; }
[data-mobile-menu].hidden { display: none; }

/* ---- Artikel / halaman konten ---- */
.article-content{line-height:1.85;color:#374151}
.article-content>*+*{margin-top:1.1em}
.article-content h1,.article-content h2,.article-content h3,.article-content h4{font-weight:700;color:#111827;line-height:1.3;margin-top:1.6em;margin-bottom:.5em}
.article-content h1:first-child,.article-content h2:first-child,.article-content h3:first-child{margin-top:0}
.article-content h1{font-size:1.65rem}
.article-content h2{font-size:1.4rem}
.article-content h3{font-size:1.2rem}
.article-content h4{font-size:1.05rem}
.article-content p{margin-bottom:0}
.article-content a{color:var(--primary);text-decoration:underline;text-underline-offset:2px}
.article-content a:hover{opacity:.8}
.article-content ul,.article-content ol{padding-left:1.4rem}
.article-content ul{list-style:disc}
.article-content ol{list-style:decimal}
.article-content li{margin-top:.35em}
.article-content blockquote{border-left:3px solid var(--primary);padding:.5rem 1rem;margin-left:0;margin-right:0;background:#f9fafb;border-radius:0 .5rem .5rem 0;color:#4b5563}
.article-content pre{background:#0f172a;color:#e2e8f0;padding:1rem;border-radius:.75rem;overflow-x:auto;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.85rem;line-height:1.6}
.article-content code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.875em;background:#f1f5f9;padding:.15em .4em;border-radius:.375rem}
.article-content pre code{background:transparent;padding:0;color:inherit}
.article-content img{max-width:100%;height:auto;border-radius:.9rem;box-shadow:0 2px 8px rgba(0,0,0,.06)}
.article-content table{width:100%;border-collapse:collapse;font-size:.9rem}
.article-content table th,.article-content table td{border:1px solid #e5e7eb;padding:.5rem .75rem;text-align:left}
.article-content table th{background:#f9fafb;font-weight:600}
.article-content hr{border:0;border-top:1px solid #e5e7eb;margin:2em 0}
</style>
</head>
<body class="bg-[#f6f7f9] text-ink font-sans antialiased min-h-screen flex flex-col">
<nav class="bg-white/95 backdrop-blur border-b border-gray-200 sticky top-0 z-40">
    <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="h-16 flex items-center justify-between gap-3">
            <a href="/" class="flex items-center gap-2 shrink-0 font-display font-extrabold text-lg tracking-tight">
    <?php if ($siteLogo !== ''): ?>
        <img src="<?= e($siteLogo) ?>" alt="<?= $siteName ?>" class="h-8 w-auto max-w-[11rem] object-contain shrink-0">
    <?php else: ?>
        <span class="w-8 h-8 rounded-lg flex items-center justify-center text-white shrink-0" style="background:var(--primary)"><?= icon('receipt', 'w-4 h-4') ?></span>
        <span class="truncate max-w-[45vw] sm:max-w-none"><?= $siteName ?></span>
    <?php endif; ?>
</a>

            <div class="hidden md:flex items-center gap-7 text-sm font-medium">
                <a href="/services.php" class="text-gray-600 hover:text-ink transition">Layanan</a>
                <a href="/blog.php" class="text-gray-600 hover:text-ink transition">Blog</a>
                <?php if (Auth::check()): ?>
                    <a href="/user/index.php" class="text-gray-600 hover:text-ink transition">Dashboard</a>
                    <a href="/user/affiliate.php" class="text-gray-600 hover:text-ink transition">Afiliasi</a>
                <?php endif; ?>
            </div>

            <div class="hidden md:flex items-center gap-4">
                <?php if (Auth::check()): ?>
                    <span class="text-xs text-gray-500 font-mono">Saldo <b class="text-ink" style="color:var(--primary)"><?= e(money(Auth::user()['balance'] ?? 0)) ?></b></span>
                    <a href="/auth/logout.php" class="text-sm text-gray-500 hover:text-red-500 transition">Keluar</a>
                <?php else: ?>
                    <a href="/auth/login.php" class="text-sm font-medium text-gray-600 hover:text-ink transition">Masuk</a>
                    <a href="/auth/register.php" class="px-4 py-2 rounded-lg text-white text-sm font-semibold hover:opacity-90 transition" style="background:var(--primary)">Daftar</a>
                <?php endif; ?>
            </div>

            <button type="button" id="navToggle" aria-expanded="false" aria-controls="mobileMenu" class="md:hidden w-10 h-10 -mr-2 flex items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100 transition">
                <span id="navIconOpen"><?= icon('menu', 'w-5 h-5') ?></span>
                <span id="navIconClose" class="hidden"><?= icon('x', 'w-5 h-5') ?></span>
            </button>
        </div>
    </div>

    <div id="mobileMenu" data-mobile-menu class="hidden md:hidden border-t border-gray-200 bg-white">
        <div class="max-w-6xl mx-auto px-4 py-3 flex flex-col text-sm font-medium">
            <a href="/services.php" class="py-2.5 text-gray-700 hover:text-ink">Layanan</a>
            <a href="/blog.php" class="py-2.5 text-gray-700 hover:text-ink">Blog</a>
            <?php if (Auth::check()): ?>
                <a href="/user/index.php" class="py-2.5 text-gray-700 hover:text-ink">Dashboard</a>
                <a href="/user/affiliate.php" class="py-2.5 text-gray-700 hover:text-ink">Afiliasi</a>
                <div class="py-2.5 flex items-center justify-between border-t border-gray-100 mt-1">
                    <span class="text-xs text-gray-500 font-mono">Saldo <b style="color:var(--primary)"><?= e(money(Auth::user()['balance'] ?? 0)) ?></b></span>
                    <a href="/auth/logout.php" class="text-red-500">Keluar</a>
                </div>
            <?php else: ?>
                <div class="flex items-center gap-3 pt-2 mt-1 border-t border-gray-100">
                    <a href="/auth/login.php" class="flex-1 text-center py-2.5 rounded-lg ring-1 ring-gray-200 text-gray-700">Masuk</a>
                    <a href="/auth/register.php" class="flex-1 text-center py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Daftar</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>
<script>
(function () {
    var btn = document.getElementById('navToggle');
    var menu = document.getElementById('mobileMenu');
    var iconOpen = document.getElementById('navIconOpen');
    var iconClose = document.getElementById('navIconClose');
    if (!btn || !menu) return;
    btn.addEventListener('click', function () {
        var isOpen = !menu.classList.contains('hidden');
        menu.classList.toggle('hidden', isOpen);
        iconOpen.classList.toggle('hidden', !isOpen);
        iconClose.classList.toggle('hidden', isOpen);
        btn.setAttribute('aria-expanded', String(!isOpen));
    });
})();
</script>
<?php pwaInstallPrompt(); ?>
<main class="max-w-6xl mx-auto px-4 sm:px-6 py-8 sm:py-12 flex-1 w-full">
<?php if ($flash): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 text-green-800 text-sm ring-1 ring-green-100"><?= e(is_array($flash) ? implode(' ', $flash) : $flash) ?></div>
<?php endif; ?>
<?php
}

function site_footer(): void
{
    $siteName = e((string) setting('site_name', 'SMM Panel'));
    $email = setting('contact_email', '');
    $phone = setting('contact_phone', '');
    $whatsapp = setting('contact_whatsapp', '');
    $address = setting('contact_address', '');
    $footerAbout = (string) setting('footer_about', 'Panel SMM terlengkap untuk kebutuhan social media Anda.');
    $siteLogo = (string) setting('site_logo', '');
    $waLink = $whatsapp !== '' ? 'https://wa.me/' . preg_replace('/[^0-9]/', '', (string) $whatsapp) : '';
    $maps = setting('maps_embed', '');
    $socials = [
        'instagram' => setting('social_instagram', ''),
        'facebook'  => setting('social_facebook', ''),
        'twitter'   => setting('social_twitter', ''),
        'telegram'  => setting('social_telegram', ''),
        'youtube'   => setting('social_youtube', ''),
    ];
    $socials = array_filter($socials);
    ?>
</main>
<footer class="bg-ink text-gray-300 mt-12 sm:mt-16">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12 sm:py-16 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-10 lg:gap-8">
        <div>
            <div class="flex items-center gap-2 font-display text-lg font-extrabold mb-3 text-white">
                <?php if ($siteLogo !== ''): ?>
                    <span class="inline-flex items-center bg-white rounded-lg px-2.5 py-1.5 shrink-0">
                        <img src="<?= e($siteLogo) ?>" alt="<?= $siteName ?>" class="h-7 w-auto max-w-[10rem] object-contain block">
                    </span>
                <?php else: ?>
                    <span class="w-7 h-7 rounded-md flex items-center justify-center shrink-0" style="background:var(--primary)"><?= icon('receipt', 'w-3.5 h-3.5 text-white') ?></span>
                    <?= $siteName ?>
                <?php endif; ?>
            </div>
            <p class="text-sm text-gray-400 leading-relaxed"><?= e($footerAbout) ?>.</p>
            <?php if ($address !== ''): ?>
                <p class="text-sm text-gray-400 mt-3"><?= e((string) $address) ?></p>
            <?php endif; ?>
            <?php if ($socials !== []): ?>
                <div class="flex gap-2 mt-4">
                    <?php foreach ($socials as $key => $url): ?>
                        <a href="<?= e((string) $url) ?>" target="_blank" rel="noopener"
                           class="w-8 h-8 rounded-full flex items-center justify-center bg-gray-800 hover:bg-white hover:text-gray-900 transition"
                           title="<?= e(ucfirst($key)) ?>">
                            <span class="text-xs font-bold"><?= e(strtoupper(substr($key, 0, 1))) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <div class="text-sm font-bold text-white uppercase tracking-wider mb-4">Kontak</div>
            <ul class="space-y-2 text-sm">
                <?php if ($email !== ''): ?>
                    <li><a href="mailto:<?= e((string) $email) ?>" class="hover:text-white"><?= e((string) $email) ?></a></li>
                <?php endif; ?>
                <?php if ($phone !== ''): ?>
                    <li><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $phone)) ?>" class="hover:text-white"><?= e((string) $phone) ?></a></li>
                <?php endif; ?>
                <?php if ($waLink !== ''): ?>
                    <li><a href="<?= e($waLink) ?>" target="_blank" rel="noopener" class="hover:text-white">WhatsApp</a></li>
                <?php endif; ?>
                <?php if ($email === '' && $phone === '' && $waLink === ''): ?>
                    <li class="text-gray-500">Belum diatur.</li>
                <?php endif; ?>
            </ul>
        </div>

        <div>
            <div class="text-sm font-bold text-white uppercase tracking-wider mb-4">Sitemap</div>
            <ul class="space-y-2 text-sm">
                <li><a href="/" class="hover:text-white">Beranda</a></li>
                <li><a href="/services.php" class="hover:text-white">Layanan</a></li>
                <li><a href="/blog.php" class="hover:text-white">Blog</a></li>
                <li><a href="/auth/register.php" class="hover:text-white">Daftar</a></li>
                <li><a href="/auth/login.php" class="hover:text-white">Login</a></li>
                <?php
                $pages = Database::pdo()->query('SELECT title, slug FROM pages WHERE status = 1 ORDER BY sort ASC, id ASC LIMIT 10')->fetchAll();
                foreach ($pages as $pg): ?>
                    <li><a href="/page.php?slug=<?= e($pg['slug']) ?>" class="hover:text-white"><?= e($pg['title']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div>
            <div class="text-sm font-bold text-white uppercase tracking-wider mb-4">Lokasi</div>
            <?php if ($maps !== ''): ?>
                <iframe src="<?= e((string) $maps) ?>" loading="lazy" title="Peta Lokasi"
                        class="w-full h-40 rounded-lg border-0" allowfullscreen></iframe>
            <?php else: ?>
                <p class="text-sm text-gray-500">Peta belum diatur.</p>
            <?php endif; ?>
        </div>
    </div>
    <div class="border-t border-gray-800">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-500 text-center sm:text-left">
            <span>&copy; <?= date('Y') ?> <?= $siteName ?> - All rights reserved</span>
            <span>Powered by <?= $siteName ?></span>
        </div>
    </div>
</footer>
<?php tableSortScript(); ?>
</body>
</html>
<?php
}