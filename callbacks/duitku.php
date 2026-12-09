<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/DepositService.php';

$deposit = new DepositService();

try {
    $result = $deposit->handleCallback('duitku', $_POST);
    if (!empty($result['ok'])) {
        http_response_code(200);
        echo 'SUCCESS';
        exit;
    }
} catch (Throwable $e) {
    error_log('Duitku callback error: ' . $e->getMessage());
}

http_response_code(400);
echo 'Invalid signature';
exit;