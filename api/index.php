<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/Database.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/includes/ProviderClient.php';
require dirname(__DIR__) . '/includes/MiraiPediaProvider.php';
require dirname(__DIR__) . '/includes/AccountingService.php';
require dirname(__DIR__) . '/includes/OrderService.php';
require __DIR__ . '/includes/ApiResponse.php';
require __DIR__ . '/includes/ApiAuth.php';

header('X-Content-Type-Options: nosniff');

$config = require dirname(__DIR__) . '/config/config.php';

if (empty($config['app']['api_enabled'])) {
    ApiResponse::error('API is disabled', [], 403);
}

$route = route();

if ($route === 'v2') {
    define('SMM_API_V2', true);
    require __DIR__ . '/v2.php';
    exit;
}

try {
    $user = ApiAuth::authenticate();

    switch ($route) {
        case 'services':
            handleServices();
            break;
        case 'profile':
        case 'balance':
            handleProfile((int) $user['user_id']);
            break;
        case 'order':
            if (method() !== 'POST') {
                ApiResponse::error('Method not allowed', [], 405);
            }
            handleOrder((int) $user['user_id']);
            break;
        case 'mass-order':
            if (method() !== 'POST') {
                ApiResponse::error('Method not allowed', [], 405);
            }
            handleMassOrder((int) $user['user_id']);
            break;
        case 'status':
            if (method() !== 'POST') {
                ApiResponse::error('Method not allowed', [], 405);
            }
            handleStatus((int) $user['user_id']);
            break;
        case 'refill':
            if (method() !== 'POST') {
                ApiResponse::error('Method not allowed', [], 405);
            }
            handleRefill((int) $user['user_id']);
            break;
        default:
            handleDocs();
    }
} catch (Throwable $e) {
    ApiResponse::error($e->getMessage(), [], 400);
}

function route(): string
{
    $query = $_GET['route'] ?? null;

    if (is_string($query) && $query !== '') {
        return strtolower(trim($query, '/'));
    }

    $uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if ($script !== '' && str_starts_with($uri, $script)) {
        $path = substr($uri, strlen($script));
    } elseif ($script !== '') {
        $base = rtrim(dirname($script), '/');
        $base = $base === '.' || $base === '/' ? '' : $base;
        $path = $base !== '' && str_starts_with($uri, $base) ? substr($uri, strlen($base)) : $uri;
    } else {
        $path = $uri;
    }

    return strtolower(explode('/', trim($path, '/'))[0] ?? '');
}

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function handleServices(): never
{
    $categoryId = isset($_GET['category_id']) ? (int) $_GET['category_id'] : null;
    $type       = isset($_GET['type']) ? trim((string) $_GET['type']) : '';

    $sql = 'SELECT id, category_id, name, type, price, price_unit, min, max, refill, cancel, refill_days, description
              FROM services
             WHERE status = 1';
    $params = [];

    if ($categoryId !== null && $categoryId > 0) {
        $sql .= ' AND category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }
    if ($type !== '') {
        $sql .= ' AND type = :type';
        $params[':type'] = $type;
    }
    $sql .= ' ORDER BY category_id ASC, id ASC';

    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();

    foreach ($services as &$s) {
        $s['price'] = (float) $s['price'];
        $s['price_unit'] = (int) $s['price_unit'];
        $s['min'] = (int) $s['min'];
        $s['max'] = (int) $s['max'];
        $s['refill'] = (int) $s['refill'] === 1;
        $s['cancel'] = (int) $s['cancel'] === 1;
    }
    unset($s);

    ApiResponse::ok($services);
}

function handleProfile(int $userId): never
{
    $stmt = Database::pdo()->prepare('SELECT id, name, username, email, balance, created_at FROM users WHERE id = :id');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if ($user === false) {
        ApiResponse::error('User tidak ditemukan.', [], 404);
    }

    ApiResponse::ok([
        'id' => (int) $user['id'],
        'name' => userDisplayName($user),
        'email' => $user['email'],
        'balance' => (float) $user['balance'],
        'created_at' => $user['created_at'],
    ]);
}

function handleOrder(int $userId): never
{
    $serviceId = isset($_POST['service_id']) ? (int) $_POST['service_id'] : 0;
    $target    = (string) ($_POST['target'] ?? '');
    $quantity  = isset($_POST['quantity']) ? (int) $_POST['quantity'] : 0;

    if ($serviceId <= 0) {
        ApiResponse::error('service_id wajib diisi.');
    }
    if ($quantity <= 0) {
        ApiResponse::error('quantity wajib diisi dan harus lebih dari 0.');
    }

    try {
        $order = (new OrderService())->createOrder($userId, $serviceId, $target, $quantity, null, null, null, 'api');
    } catch (RuntimeException $e) {
        ApiResponse::error($e->getMessage());
    }

    ApiResponse::ok($order, 'Order berhasil dibuat.');
}

function handleMassOrder(int $userId): never
{
    $raw = (string) ($_POST['orders'] ?? '');
    $items = is_array($raw = json_decode($raw, true)) ? $raw : [];

    if (!is_array($items) || $items === []) {
        ApiResponse::error('orders wajib berupa JSON array [{service_id, target, quantity}]');
    }

    try {
        $results = (new OrderService())->createMassOrder($userId, $items, 'api');
    } catch (RuntimeException $e) {
        ApiResponse::error($e->getMessage());
    }

    ApiResponse::ok($results, 'Order massal diproses.');
}

function handleStatus(int $userId): never
{
    $orderIdsRaw = (string) ($_POST['order_id'] ?? $_POST['order_ids'] ?? '');
    $liveRaw     = $_POST['live'] ?? '0';
    $live        = !in_array(strtolower((string) $liveRaw), ['0', 'false', 'no', 'off'], true);

    if (trim($orderIdsRaw) === '') {
        ApiResponse::error('order_id wajib diisi, dapat dipisahkan dengan koma.');
    }

    $orderIds = array_filter(array_map('intval', explode(',', $orderIdsRaw)), fn (int $id) => $id > 0);
    if ($orderIds === []) {
        ApiResponse::error('order_id tidak valid.');
    }

    $list = (new OrderService())->status($userId, $orderIds, $live);
    ApiResponse::ok($list);
}

function handleRefill(int $userId): never
{
    $orderId = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    if ($orderId <= 0) {
        ApiResponse::error('order_id wajib diisi.');
    }

    try {
        $result = (new OrderService())->createRefill($userId, $orderId);
    } catch (RuntimeException $e) {
        ApiResponse::error($e->getMessage());
    }

    ApiResponse::ok($result, 'Refill berhasil diajukan.');
}

function handleDocs(): never
{
    ApiResponse::ok([
        'name' => 'SMM Panel REST API',
        'version' => '1.0',
        'authentication' => [
            'type' => 'API Key',
            'header' => 'Authorization: Bearer <API_KEY>',
            'alternatives' => ['X-Api-Key: <API_KEY>', 'POST param api_key'],
        ],
        'endpoints' => [
            ['method' => 'GET',  'path' => '/api/services',   'params' => 'category_id, type (optional)'],
            ['method' => 'GET',  'path' => '/api/profile',    'params' => '-'],
            ['method' => 'GET',  'path' => '/api/balance',    'params' => '-'],
            ['method' => 'POST', 'path' => '/api/order',      'params' => 'service_id, target, quantity'],
            ['method' => 'POST', 'path' => '/api/mass-order', 'params' => 'orders (JSON array)'],
            ['method' => 'POST', 'path' => '/api/status',     'params' => 'order_id (comma separated), live'],
            ['method' => 'POST', 'path' => '/api/refill',     'params' => 'order_id'],
        ],
    ]);
}