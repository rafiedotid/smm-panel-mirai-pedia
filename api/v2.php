<?php

declare(strict_types=1);

if (!defined('SMM_API_V2')) {
    require dirname(__DIR__) . '/includes/Database.php';
    require dirname(__DIR__) . '/includes/functions.php';
    require dirname(__DIR__) . '/includes/ProviderClient.php';
    require dirname(__DIR__) . '/includes/MiraiPediaProvider.php';
    require dirname(__DIR__) . '/includes/AccountingService.php';
    require dirname(__DIR__) . '/includes/OrderService.php';
    require dirname(__DIR__) . '/includes/DepositService.php';
    require __DIR__ . '/includes/ApiResponse.php';
    require __DIR__ . '/includes/ApiAuth.php';
}

header('X-Content-Type-Options: nosniff');

$config = require dirname(__DIR__) . '/config/config.php';
if (empty($config['app']['api_enabled'])) {
    v2Error('API is disabled', 403);
}

function param(string $name): string
{
    $v = $_POST[$name] ?? $_GET[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}

function v2Json(array $payload, int $httpCode = 200): never
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function v2Error(string $message, int $httpCode = 400): never
{
    v2Json(['error' => true, 'message' => $message], $httpCode);
}

function v2Ok(array $payload = []): never
{
    v2Json($payload);
}

function v2Status(string $status): string
{
    return match (strtolower($status)) {
        'pending' => 'Pending',
        'processing' => 'Processing',
        'in_progress', 'inprogress' => 'In progress',
        'partial' => 'Partial',
        'completed', 'complete', 'success' => 'Completed',
        'error', 'failed' => 'Canceled',
        'canceled', 'cancelled', 'cancel' => 'Canceled',
        default => ucfirst($status),
    };
}

$user = ApiAuth::authenticate();
$uid = (int) $user['user_id'];

$action = strtolower(param('action'));

switch ($action) {
    case 'balance':
        $stmt = Database::pdo()->prepare('SELECT balance FROM users WHERE id = :id');
        $stmt->execute([':id' => $uid]);
        v2Ok([
            'balance' => (string) sprintf('%.5f', (float) $stmt->fetchColumn()),
            'currency' => (string) setting('currency', 'IDR'),
        ]);

    case 'services':
        $type = param('type');
        $where = ' WHERE s.status = 1';
        $params = [];
        if ($type !== '') {
            $where .= ' AND s.type = :t';
            $params[':t'] = serviceTypeToRaw($type);
        }
        $stmt = Database::pdo()->prepare(
            'SELECT s.id, s.name, s.type, s.price, s.min, s.max, s.refill, s.cancel, c.name AS category
               FROM services s LEFT JOIN categories c ON c.id = s.category_id' . $where . ' ORDER BY c.sort ASC, s.id ASC'
        );
        $stmt->execute($params);
        $list = [];
        foreach ($stmt->fetchAll() as $s) {
            $list[] = [
                'service' => (int) $s['id'],
                'name' => $s['name'],
                'type' => serviceTypeLabel((string) $s['type']),
                'category' => (string) ($s['category'] ?? 'General'),
                'rate' => (string) sprintf('%.5f', (float) $s['price']),
                'min' => (string) $s['min'],
                'max' => (string) $s['max'],
                'refill' => (int) $s['refill'] === 1,
                'cancel' => (int) $s['cancel'] === 1,
            ];
        }
        v2Ok($list);

    case 'add':
        $serviceId = (int) param('service');
        $target = param('link');
        $quantity = (int) param('quantity');
        $runs = (int) param('runs');
        $interval = (int) param('interval');
        $comments = param('comments');
        $username = param('username');

        // Validasi Mutlak (Semua tipe butuh ini)
        if ($serviceId <= 0) {
            v2Error('Parameter service wajib diisi.');
        }
        if ($target === '') {
            v2Error('Parameter link wajib diisi.');
        }

        // Siapkan custom parameter
        $custom = [];
        
        // Deteksi Custom Comments
        if ($comments !== '') {
            $custom['comments'] = $comments;
            // Standar internasional: quantity pada custom comments dihitung dari baris komentar
            $commentsArray = explode("\n", str_replace("\r", "", $comments));
            $quantity = count(array_filter($commentsArray, 'trim'));
        } 
        
        // Deteksi Comment Likes
        if ($username !== '') {
            $custom['username'] = $username;
        }

        // Standar internasional untuk "Package" tidak mengirim quantity (nilainya 0).
        // Kita asumsikan jika tidak ada quantity dan tidak ada comments, biarkan OrderService yang menolak 
        // jika ternyata layanan tersebut BUKAN tipe package.
        // HAPUS blokir mutlak "if ($quantity <= 0) v2Error(...)" di sini.

        try {
            // Lempar ke OrderService. 
            // Pastikan OrderService Anda punya logika untuk memvalidasi apakah layanan ini 
            // butuh quantity atau merupakan tipe package.
            $order = (new OrderService())->createOrder(
                $uid, 
                $serviceId, 
                $target, 
                $quantity, 
                $runs > 0 ? $runs : null, 
                $interval > 0 ? $interval : null, 
                null, 
                'api', 
                $custom
            );
        } catch (Throwable $e) {
            v2Error($e->getMessage());
        }
        
        v2Ok([
            'order' => (string) $order['id'],
        ]);

    case 'status':
        $orderId = (int) param('order');
        $ordersRaw = param('orders');
        if ($orderId > 0) {
            $ids = [$orderId];
        } elseif ($ordersRaw !== '') {
            $ids = array_filter(array_map('intval', explode(',', $ordersRaw)), fn(int $id) => $id > 0);
            $ids = array_slice($ids, 0, 100);
        } else {
            v2Error('Parameter order wajib diisi.');
        }
        $list = (new OrderService())->status($uid, $ids);
        if ($orderId > 0) {
            $o = $list[0] ?? null;
            if ($o === null || isset($o['error'])) {
                v2Error('Order tidak ditemukan.', 404);
            }
            v2Ok([
                'charge' => (string) sprintf('%.5f', (float) $o['price']),
                'start_count' => (string) $o['start_count'],
                'status' => v2Status((string) $o['status']),
                'remains' => (string) $o['remains'],
                'currency' => (string) setting('currency', 'IDR'),
            ]);
        }
        $result = [];
        foreach ($list as $o) {
            if (isset($o['error'])) {
                $result[(string) $o['id']] = ['error' => 'Incorrect order ID'];
            } else {
                $result[(string) $o['id']] = [
                    'charge' => (string) sprintf('%.5f', (float) $o['price']),
                    'start_count' => (string) $o['start_count'],
                    'status' => v2Status((string) $o['status']),
                    'remains' => (string) $o['remains'],
                    'currency' => (string) setting('currency', 'IDR'),
                ];
            }
        }
        v2Ok($result);

    case 'refill':
        $orderId = (int) param('order');
        $ordersRaw = param('orders');
        if ($orderId > 0) {
            try {
                $result = (new OrderService())->createRefill($uid, $orderId);
            } catch (Throwable $e) {
                v2Error($e->getMessage());
            }
            v2Ok(['refill' => (string) $result['refill_id']]);
        }
        $orderIds = array_filter(array_map('intval', explode(',', $ordersRaw)), fn(int $id) => $id > 0);
        $orderIds = array_slice($orderIds, 0, 100);
        if ($orderIds === []) {
            v2Error('Parameter orders wajib diisi.');
        }
        $results = [];
        foreach ($orderIds as $oid) {
            try {
                $r = (new OrderService())->createRefill($uid, $oid);
                $results[] = ['order' => (string) $oid, 'refill' => (string) $r['refill_id']];
            } catch (Throwable) {
                $results[] = ['order' => (string) $oid, 'refill' => ['error' => 'Incorrect order ID']];
            }
        }
        v2Ok($results);

    case 'refill_status':
        $refillId = (int) param('refill');
        $refillsRaw = param('refills');
        if ($refillId > 0) {
            $stmt = Database::pdo()->prepare(
                'SELECT r.* FROM refills r JOIN orders o ON o.id = r.order_id WHERE r.id = :id AND o.user_id = :uid'
            );
            $stmt->execute([':id' => $refillId, ':uid' => $uid]);
            $refill = $stmt->fetch();
            if ($refill === false) {
                v2Error('Refill not found', 404);
            }
            v2Ok([
                'status' => v2Status((string) $refill['status']),
            ]);
        }
        $refillIds = array_filter(array_map('intval', explode(',', $refillsRaw)), fn(int $id) => $id > 0);
        $refillIds = array_slice($refillIds, 0, 100);
        if ($refillIds === []) {
            v2Error('Parameter refills wajib diisi.');
        }
        $results = [];
        foreach ($refillIds as $rid) {
            $stmt = Database::pdo()->prepare(
                'SELECT r.* FROM refills r JOIN orders o ON o.id = r.order_id WHERE r.id = :id AND o.user_id = :uid'
            );
            $stmt->execute([':id' => $rid, ':uid' => $uid]);
            $refill = $stmt->fetch();
            if ($refill === false) {
                $results[] = ['refill' => (string) $rid, 'status' => ['error' => 'Refill not found']];
            } else {
                $results[] = ['refill' => (string) $rid, 'status' => v2Status((string) $refill['status'])];
            }
        }
        v2Ok($results);

    case 'cancel':
        $ordersRaw = param('orders');
        if ($ordersRaw === '') {
            v2Error('Parameter orders wajib diisi.');
        }
        $orderIds = array_filter(array_map('intval', explode(',', $ordersRaw)), fn(int $id) => $id > 0);
        $orderIds = array_slice($orderIds, 0, 100);
        $results = [];
        foreach ($orderIds as $oid) {
            $stmt = Database::pdo()->prepare('SELECT id, status FROM orders WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $oid, ':uid' => $uid]);
            $order = $stmt->fetch();
            if ($order === false) {
                $results[] = ['order' => (string) $oid, 'cancel' => ['error' => 'Incorrect order ID']];
            } else {
                $pdo = Database::pdo();
                $pdo->prepare("UPDATE orders SET status = 'canceled', updated_at = NOW() WHERE id = :id")
                    ->execute([':id' => $oid]);
                $results[] = ['order' => (string) $oid, 'cancel' => (string) $oid];
            }
        }
        v2Ok($results);

    default:
        v2Error('Action tidak dikenal. Gunakan: balance, services, add, status, refill, refill_status, cancel', 404);
}
