<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/OrderService.php';

Auth::requireLogin();
$user = Auth::user();

$serviceId = (int) ($_GET['service_id'] ?? 0);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($serviceId <= 0) {
    echo json_encode(['error' => true, 'message' => 'service_id wajib diisi.']);
    exit;
}

$pdo = Database::pdo();

$stmt = $pdo->prepare('SELECT name FROM services WHERE id = :id AND status = 1');
$stmt->execute([':id' => $serviceId]);
$name = (string) $stmt->fetchColumn();
if ($name === '') {
    echo json_encode(['error' => true, 'message' => 'Layanan tidak ditemukan.']);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT
        COUNT(*) AS total,
        SUM(status = \'completed\') AS completed,
        SUM(status = \'canceled\') AS failed,
        SUM(status IN (\'pending\', \'processing\', \'in_progress\', \'partial\')) AS processing,
        AVG(CASE WHEN status = \'completed\' AND updated_at > created_at
                 THEN TIMESTAMPDIFF(SECOND, created_at, updated_at) END) AS avg_seconds
     FROM orders WHERE service_id = :sid'
);
$stmt->execute([':sid' => $serviceId]);
$s = $stmt->fetch();

$total = (int) $s['total'];
$completed = (int) $s['completed'];
$successRate = $total > 0 ? round($completed / $total * 100, 1) : 0;

$stmt = $pdo->prepare(
    'SELECT id, quantity, created_at, updated_at,
            TIMESTAMPDIFF(SECOND, created_at, updated_at) AS dur
       FROM orders
      WHERE service_id = :sid AND status = \'completed\'
      ORDER BY id DESC LIMIT 5'
);
$stmt->execute([':sid' => $serviceId]);
$recent = [];
foreach ($stmt->fetchAll() as $o) {
    $recent[] = [
        'id' => (int) $o['id'],
        'quantity' => (int) $o['quantity'],
        'created_at' => $o['created_at'],
        'updated_at' => $o['updated_at'],
        'duration' => max(0, (int) $o['dur']),
    ];
}

echo json_encode([
    'error' => false,
    'service_id' => $serviceId,
    'name' => $name,
    'total_orders' => $total,
    'completed' => $completed,
    'success_rate' => $successRate,
    'failed' => (int) $s['failed'],
    'processing' => (int) $s['processing'],
    'avg_duration' => $s['avg_seconds'] !== null ? (int) round((float) $s['avg_seconds']) : 0,
    'recent_completed' => $recent,
], JSON_UNESCAPED_UNICODE);
