<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');

$base = rtrim((string) setting('app_url', ''), '/');
if ($base === '') {
    $base = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc><?= e($base) ?>/</loc><priority>1.0</priority></url>
    <url><loc><?= e($base) ?>/services.php</loc><priority>0.9</priority></url>
    <url><loc><?= e($base) ?>/blog.php</loc><priority>0.7</priority></url>
<?php
$stmt = Database::pdo()->query(
    "SELECT slug, updated_at FROM posts WHERE status = 1 ORDER BY updated_at DESC LIMIT 500"
);
foreach ($stmt->fetchAll() as $p) {
    ?>
    <url>
        <loc><?= e($base) ?>/blog.php?slug=<?= e($p['slug']) ?></loc>
        <lastmod><?= e(date('c', strtotime((string) $p['updated_at']))) ?></lastmod>
        <priority>0.6</priority>
    </url>
<?php }
$stmt = Database::pdo()->query(
    "SELECT slug, updated_at FROM pages WHERE status = 1 ORDER BY sort ASC, id ASC"
);
foreach ($stmt->fetchAll() as $p) {
    ?>
    <url>
        <loc><?= e($base) ?>/page.php?slug=<?= e($p['slug']) ?></loc>
        <lastmod><?= e(date('c', strtotime((string) $p['updated_at']))) ?></lastmod>
        <priority>0.5</priority>
    </url>
<?php }
$stmt = Database::pdo()->query(
    "SELECT url, priority FROM sitemap_urls WHERE status = 1 ORDER BY sort ASC, id ASC"
);
foreach ($stmt->fetchAll() as $u) {
    $loc = (string) $u['url'];
    if (!preg_match('#^https?://#i', $loc)) {
        $loc = $base . '/' . ltrim($loc, '/');
    }
    ?>
    <url>
        <loc><?= e($loc) ?></loc>
        <priority><?= e($u['priority']) ?></priority>
    </url>
<?php } ?>
</urlset>