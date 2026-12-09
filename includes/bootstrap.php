<?php

declare(strict_types=1);

error_reporting(E_ALL);

$config = require __DIR__ . '/../config/config.php';

require __DIR__ . '/Database.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/Csrf.php';
require __DIR__ . '/Validator.php';
require __DIR__ . '/Auth.php';

Auth::init();

date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Jakarta');

if (!empty($config['app']['maintenance']) || setting('maintenance') === '1') {
    $allowedIp = trim((string) setting('maintenance_ip', ''));
    if (clientIp() !== $allowedIp) {
        http_response_code(503);
        echo '<h1>Maintenance</h1><p>Sedang maintenance, silakan kembali nanti.</p>';
        exit;
    }
}

if (!empty($config['app']['debug'])) {
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}