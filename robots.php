<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');

$base = rtrim((string) setting('app_url', ''), '/');
if ($base === '') {
    $base = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin/\n";
echo "Disallow: /user/\n";
echo "Disallow: /api/\n";
echo "Disallow: /callbacks/\n";
echo "Disallow: /cron/\n";
echo "\n";
echo 'Sitemap: ' . $base . "/sitemap.php\n";
