<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/DepositService.php';

$deposit = new DepositService();

try {
    $result = $deposit->handleCallback('paydisini', $_POST);
    if (!empty($result['ok'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => 'true']);
        exit;
    }
} catch (Throwable $e) {
    // Log error tanpa membocorkan secret ke responden
    error_log('PayDisini callback error: ' . $e->getMessage());
}

header('Content-Type: application/json');
echo json_encode(['success' => 'false']);
exit;