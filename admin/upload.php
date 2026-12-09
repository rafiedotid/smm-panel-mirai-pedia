<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

header('Content-Type: application/json; charset=utf-8');

function uploadError(string $msg, int $code = 400): never
{
    http_response_code($code);
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    uploadError('Metode tidak diizinkan.', 405);
}

Csrf::check();

$me = Auth::user();

$file = $_FILES['file'] ?? null;
if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    uploadError('Pilih file gambar terlebih dahulu.');
}

if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
    uploadError('Upload gagal (kode ' . (int) $file['error'] . ').');
}

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'image/svg+xml' => 'svg',
    'image/x-icon'  => 'ico',
    'image/vnd.microsoft.icon' => 'ico',
];

$maxSize = 5 * 1024 * 1024;

if ((int) $file['size'] > $maxSize) {
    uploadError('Ukuran file maksimal 5 MB.');
}

$mime = (string) ($file['type'] ?? '');
$ext = $allowed[$mime] ?? '';
if ($ext === '') {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo !== false) {
        $detected = (string) finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $ext = $allowed[$detected] ?? '';
    }
}
if ($ext === '') {
    uploadError('Tipe file tidak didukung. Gunakan JPG, PNG, GIF, WEBP, SVG, atau ICO.');
}

if (!is_uploaded_file($file['tmp_name'])) {
    uploadError('File tidak valid.');
}

$dir = dirname(__DIR__) . '/assets/uploads';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    uploadError('Folder upload tidak tersedia.', 500);
}

do {
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
} while (file_exists($dest));

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    uploadError('Gagal menyimpan file.', 500);
}

$baseUrl = rtrim((string) setting('app_url', ''), '/');
$url = ($baseUrl !== '' ? $baseUrl : '') . '/assets/uploads/' . $name;

logAdmin((int) $me['id'], 'upload image ' . $name, 'uploads', $name);

echo json_encode(['url' => $url], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
