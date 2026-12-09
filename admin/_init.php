<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/AccountingService.php';
require __DIR__ . '/_layout.php';
Auth::requireAdmin();