<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$siteName = (string) setting('site_name', 'SMM Panel');
$shortName = mb_substr($siteName, 0, 12);
$primary = (string) setting('primary_color', '#6879ef');
$siteLogo = (string) setting('site_logo', '');

// Kalau admin sudah upload logo sendiri, pakai itu untuk semua ukuran icon.
// Kalau belum, pakai icon default bawaan panel.
if ($siteLogo !== '') {
    $icons = [
        ['src' => $siteLogo, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $siteLogo, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
    ];
} else {
    $icons = [
        ['src' => '/assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/assets/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/assets/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ];
}

$manifest = [
    'name' => $siteName,
    'short_name' => $shortName,
    'description' => (string) setting('seo_desc', 'Panel SMM terlengkap untuk kebutuhan social media Anda.'),
    'start_url' => '/?pwa=1',
    'id' => '/',
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'portrait-primary',
    'background_color' => '#f6f7f9',
    'theme_color' => $primary,
    'lang' => 'id',
    'icons' => $icons,
    'shortcuts' => [
        [
            'name' => 'Buat Order',
            'short_name' => 'Order',
            'url' => '/user/order.php',
            'icons' => [['src' => $icons[0]['src'], 'sizes' => '192x192']],
        ],
        [
            'name' => 'Deposit',
            'short_name' => 'Deposit',
            'url' => '/user/deposit.php',
            'icons' => [['src' => $icons[0]['src'], 'sizes' => '192x192']],
        ],
    ],
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
