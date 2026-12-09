<?php

declare(strict_types=1);

require_once __DIR__ . '/ProviderClient.php';
require_once __DIR__ . '/MiraiPediaProvider.php';
require_once __DIR__ . '/AccountingService.php';

/**
 * Logika order: buat order, cek status, refill, mass order.
 * Dipakai oleh user panel maupun API.
 */
final class OrderService
{
    public function createOrder(int $userId, int $serviceId, string $target, int $quantity, ?int $explicitProviderServiceId = null, ?int $providerId = null, ?string $customRef = null, string $source = 'web', array $custom = []): array
    {
        $pdo = Database::pdo();

        $service = $this->loadService($serviceId);
        if ($service === false) {
            throw new RuntimeException('Service tidak ditemukan atau nonaktif.');
        }

        $target = trim($target);
        if ($target === '') {
            throw new RuntimeException('Target wajib diisi.');
        }

        if ($quantity < (int) $service['min'] || $quantity > (int) $service['max']) {
            throw new RuntimeException(sprintf('Jumlah harus antara %d dan %d.', (int) $service['min'], (int) $service['max']));
        }

        $priceUnit    = max(1, (int) ($service['price_unit'] ?? 1000));
        $basePrice    = $this->resolveUserPrice($userId, (int) $service['id']);
        $totalPrice   = round($basePrice * $quantity / $priceUnit, 2);
        $providerCost = round((float) $service['provider_price'] * $quantity / $priceUnit, 2);

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT balance FROM users WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch();
            if ($user === false) {
                throw new RuntimeException('Akun tidak ditemukan.');
            }
            if ((float) $user['balance'] < $totalPrice) {
                throw new RuntimeException('Saldo tidak mencukupi.');
            }

            // Blokir duplikat: target+service yang sama tak boleh punya order berjalan.
            // Status partial tetap boleh order lagi.
            $dup = $pdo->prepare(
                "SELECT id FROM orders
                  WHERE user_id = :uid AND service_id = :sid AND target = :t
                    AND status IN ('pending', 'processing', 'in_progress')
                  LIMIT 1"
            );
            $dup->execute([':uid' => $userId, ':sid' => $service['id'], ':t' => $target]);
            if ($dup->fetch() !== false) {
                throw new RuntimeException('Masih ada order aktif untuk target ini. Selesaikan order yang berjalan sebelum order lagi.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO orders
                    (user_id, service_id, provider_id, provider_service_id, target, comments, username, quantity,
                     price, provider_cost, status, start_count, remains, source)
                 VALUES
                    (:user_id, :service_id, :provider_id, :provider_service_id, :target, :comments, :username, :quantity,
                     :price, :provider_cost, \'pending\', 0, 0, :source)'
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':service_id' => $service['id'],
                ':provider_id' => $service['provider_id'],
                ':provider_service_id' => $service['provider_service_id'],
                ':target' => $target,
                ':comments' => trim((string) ($custom['comments'] ?? '')) !== '' ? (string) $custom['comments'] : null,
                ':username' => trim((string) ($custom['username'] ?? '')) !== '' ? (string) $custom['username'] : null,
                ':quantity' => $quantity,
                ':price' => $totalPrice,
                ':provider_cost' => $providerCost,
                ':source' => $source === 'api' ? 'api' : 'web',
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE users SET balance = balance - :amount WHERE id = :id')
                ->execute([':amount' => $totalPrice, ':id' => $userId]);

            try {
                $client = $this->resolveClient((int) $service['provider_id']);
                $result = $client->createOrder((int) $service['provider_service_id'], $target, $quantity, $custom);
                $providerRefId = (string) ($result['ref_id'] ?? '');
                if ($providerRefId === '') {
                    throw new RuntimeException('Provider tidak mengembalikan ref_id.');
                }

                $status = $client->mapStatus((string) ($result['status'] ?? 'pending'));

                $pdo->prepare(
                    'UPDATE orders SET provider_ref_id = :ref, status = :status,
                            start_count = :sc, remains = :rem
                      WHERE id = :id'
                )->execute([
                    ':ref' => $providerRefId, ':status' => $status,
                    ':sc' => (int) ($result['start_count'] ?? 0), ':rem' => (int) ($result['remains'] ?? 0),
                    ':id' => $orderId,
                ]);
            } catch (Throwable $e) {
                // Rollback order + saldo dalam transaksi yang sama
                $pdo->prepare("UPDATE orders SET status = 'canceled', updated_at = NOW() WHERE id = :id")
                    ->execute([':id' => $orderId]);
                throw new RuntimeException('Provider gagal memproses order: ' . $e->getMessage(), 0, $e);
            }

            $acct = new AccountingService();
            $acct->record('order_revenue', $totalPrice, 'Order #' . $orderId . ' - ' . $service['name'], (string) $orderId);
            $acct->record('provider_cost', -$providerCost, 'Provider cost Order #' . $orderId, (string) $orderId);
            $acct->logMutation($userId, 'order', -$totalPrice, 'Order #' . $orderId . ' - ' . $service['name'], (string) $orderId);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [
            'id' => $orderId,
            'service_id' => (int) $service['id'],
            'service_name' => $service['name'],
            'target' => $target,
            'quantity' => $quantity,
            'price' => $totalPrice,
            'status' => $status ?? 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function createMassOrder(int $userId, array $items, string $source = 'web'): array
    {
        if ($items === []) {
            throw new RuntimeException('Tidak ada order yang dikirim.');
        }
        if (count($items) > 100) {
            throw new RuntimeException('Maksimal 100 order per batch.');
        }

        $results = [];
        foreach ($items as $item) {
            $serviceId = (int) ($item['service_id'] ?? 0);
            $target    = (string) ($item['target'] ?? '');
            $quantity  = (int) ($item['quantity'] ?? 0);

            if ($serviceId <= 0 || $target === '' || $quantity <= 0) {
                $results[] = ['error' => 'Parameter tidak lengkap', 'service_id' => $serviceId, 'target' => $target];
                continue;
            }

            try {
                $results[] = $this->createOrder($userId, $serviceId, $target, $quantity, null, null, null, $source);
            } catch (Throwable $e) {
                $results[] = ['error' => $e->getMessage(), 'service_id' => $serviceId, 'target' => $target];
            }
        }

        return $results;
    }

    public function status(int $userId, array $orderIds, bool $live = false): array
    {
        $pdo = Database::pdo();
        $list = [];

        foreach ($orderIds as $orderId) {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $orderId, ':uid' => $userId]);
            $order = $stmt->fetch();

            if ($order === false) {
                $list[] = ['error' => 'Order tidak ditemukan'];
                continue;
            }

            if ($live && !empty($order['provider_ref_id'])) {
                $this->refreshFromProvider($order);
                $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id');
                $stmt->execute([':id' => $orderId]);
                $order = $stmt->fetch();
            }

            $list[] = $this->orderPayload($order);
        }

        return $list;
    }

    public function createRefill(int $userId, int $orderId): array
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT o.*, s.refill AS service_refill, s.refill_days, s.name AS service_name
               FROM orders o JOIN services s ON s.id = o.service_id
              WHERE o.id = :id AND o.user_id = :uid'
        );
        $stmt->execute([':id' => $orderId, ':uid' => $userId]);
        $order = $stmt->fetch();

        if ($order === false) {
            throw new RuntimeException('Order tidak ditemukan.');
        }
        if ((int) $order['service_refill'] !== 1) {
            throw new RuntimeException('Service ini tidak mendukung refill.');
        }
        if (!in_array($order['status'], ['completed', 'partial'], true)) {
            throw new RuntimeException('Refill hanya untuk order completed/partial.');
        }
        if (empty($order['provider_ref_id'])) {
            throw new RuntimeException('Order tidak memiliki referensi provider.');
        }

        $client = $this->resolveClient((int) $order['provider_id']);
        $result = $client->createRefill((string) $order['provider_ref_id']);
        $providerRefillId = (string) ($result['ref_id'] ?? '');

        $pdo->prepare(
            'INSERT INTO refills (order_id, provider_refill_id, status, created_at, updated_at)
             VALUES (:order_id, :refill_id, \'pending\', NOW(), NOW())'
        )->execute([':order_id' => $orderId, ':refill_id' => $providerRefillId]);

        return [
            'order_id' => $orderId,
            'refill_id' => (int) $pdo->lastInsertId(),
            'provider_refill_id' => $providerRefillId,
            'status' => 'pending',
        ];
    }

    public function refreshOrder(int $orderId): void
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM orders WHERE id = :id');
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch();
        if ($order !== false && !empty($order['provider_ref_id'])) {
            $this->refreshFromProvider($order);
        }
    }

    private function refreshFromProvider(array &$order): void
    {
        try {
            $client = $this->resolveClient((int) $order['provider_id']);
            $data = $client->orderStatus((string) $order['provider_ref_id']);
            $detail = $data[(string) $order['provider_ref_id']] ?? $data;

            if (!is_array($detail) || isset($detail['error'])) {
                return;
            }

            $status = $client->mapStatus((string) ($detail['status'] ?? $order['status']));
            $startCount = (int) ($detail['start_count'] ?? $order['start_count']);
            $remains = (int) ($detail['remains'] ?? $order['remains']);
            
            // --- LOGIC AUTO REFUND ---
            $isRefunded = (int) ($order['is_refunded'] ?? 0);
            $shouldRefund = ($isRefunded === 0 && in_array($status, ['canceled', 'partial'], true));

            // 1. Update status & progress ke database lebih dulu
            Database::pdo()->prepare(
                'UPDATE orders SET status = :status, start_count = :sc, remains = :rem, updated_at = NOW()
                 WHERE id = :id'
            )->execute([
                ':status' => $status,
                ':sc' => $startCount,
                ':rem' => $remains,
                ':id' => $order['id'],
            ]);

            // 2. Eksekusi proses refund ke saldo user jika diperlukan
            if ($shouldRefund) {
                $quantity = max(1, (int) $order['quantity']);
                
                // Normalisasi SMM Panel: Kalau status 'canceled', otomatis anggap sisa sama dengan jumlah order
                // (Mencegah bug dari API pusat yang kadang ngasih remains = 0 padahal orderan gagal total)
                $calcRemains = ($status === 'canceled') ? $quantity : $remains;
                $calcRemains = min(max(0, $calcRemains), $quantity);
                
                $price = (float) $order['price'];
                $full = $calcRemains >= $quantity;
                
                // Kalkulasi nominal (Full vs Parsial)
                $refundAmount = $full ? $price : round($price * $calcRemains / $quantity, 2);
                $refundAmount = min($refundAmount, $price);

                if ($refundAmount > 0) {
                    (new AccountingService())->refundOrder(
                        (int) $order['id'], 
                        (int) $order['user_id'], 
                        $refundAmount, 
                        $full ? 'canceled' : 'partial'
                    );
                }
                
                // Update array state agar tak dieksekusi berulang kali dalam satu runtime
                $order['is_refunded'] = 1; 
            }
            // --- END LOGIC AUTO REFUND ---

            $order['status'] = $status;
            $order['start_count'] = $startCount;
            $order['remains'] = $remains;
        } catch (Throwable $e) {
            // Provider tidak terjangkau: biarkan status tersimpan.
            error_log('Error refresh order #' . $order['id'] . ': ' . $e->getMessage());
        }
    }
    
    private function resolveClient(int $providerId): ProviderClient
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM providers WHERE id = :id AND status = 1');
        $stmt->execute([':id' => $providerId]);
        $provider = $stmt->fetch();

        if ($provider === false) {
            throw new RuntimeException('Provider tidak aktif.');
        }

        $adapter = $provider['adapter'];
        $creds = providerCredentials($providerId);

        $provider['api_key']    = $creds['api_key'];
        $provider['secret_key'] = $creds['secret_key'];

        return match ($adapter) {
            'mirai_pedia' => new MiraiPediaProvider($provider),
            default => throw new RuntimeException("Adapter provider '$adapter' tidak dikenali."),
        };
    }

    private function loadService(int $serviceId): array|false
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM services WHERE id = :id AND status = 1'
        );
        $stmt->execute([':id' => $serviceId]);
        return $stmt->fetch();
    }

    public function resolveUserPrice(int $userId, int $serviceId): float
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT s.price FROM services s WHERE s.id = :sid'
        );
        $stmt->execute([':sid' => $serviceId]);
        $service = $stmt->fetch();
        if ($service === false) {
            throw new RuntimeException('Service tidak ditemukan.');
        }
        $basePrice = (float) $service['price'];

        $custom = $this->customPriceFor($pdo, $userId, $serviceId);
        if ($custom !== false && (float) $custom['special_price'] > 0) {
            if (($custom['price_type'] ?? 'flat') === 'percent') {
                return round($basePrice * (1 - (float) $custom['special_price'] / 100), 2);
            }
            return (float) $custom['special_price'];
        }

        $stmt = $pdo->prepare('SELECT user_group_id FROM users WHERE id = :uid');
        $stmt->execute([':uid' => $userId]);
        $userRow = $stmt->fetch();
        $groupId = $userRow === false ? null : (int) $userRow['user_group_id'];

        if ($groupId > 0) {
            $custom = $this->customPriceForGroup($pdo, $groupId, $serviceId);
            if ($custom !== false && (float) $custom['special_price'] > 0) {
                if (($custom['price_type'] ?? 'flat') === 'percent') {
                    return round($basePrice * (1 - (float) $custom['special_price'] / 100), 2);
                }
                return (float) $custom['special_price'];
            }
        }

        $stmt = $pdo->prepare(
            'SELECT COALESCE(g.discount_percentage, 0) AS discount_percentage
               FROM users u
               LEFT JOIN user_groups g ON g.id = u.user_group_id
              WHERE u.id = :uid'
        );
        $stmt->execute([':uid' => $userId]);
        $discount = (float) ($stmt->fetch()['discount_percentage'] ?? 0);
        if ($discount > 0) {
            $basePrice = $basePrice * (1 - $discount / 100);
        }

        return round($basePrice, 2);
    }

    private function customPriceFor(PDO $pdo, int $userId, int $serviceId): array|false
    {
        $stmt = $pdo->prepare(
            'SELECT special_price, price_type FROM custom_prices
              WHERE user_id = :uid AND service_id = :sid
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':sid' => $serviceId]);
        return $stmt->fetch();
    }

    private function customPriceForGroup(PDO $pdo, int $groupId, int $serviceId): array|false
    {
        $stmt = $pdo->prepare(
            'SELECT special_price, price_type FROM custom_prices
              WHERE user_group_id = :gid AND service_id = :sid
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':gid' => $groupId, ':sid' => $serviceId]);
        return $stmt->fetch();
    }

    private function orderPayload(array $order): array
    {
        $serviceName = '';
        $stmt = Database::pdo()->prepare('SELECT name FROM services WHERE id = :id');
        $stmt->execute([':id' => $order['service_id']]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $serviceName = (string) $row['name'];
        }

        return [
            'id' => (int) $order['id'],
            'service_id' => (int) $order['service_id'],
            'service_name' => $serviceName,
            'target' => $order['target'],
            'quantity' => (int) $order['quantity'],
            'price' => (float) $order['price'],
            'status' => $order['status'],
            'provider_ref' => $order['provider_ref_id'],
            'start_count' => (int) $order['start_count'],
            'remains' => (int) $order['remains'],
            'source' => $order['source'] ?? 'web',
            'is_refunded' => (int) ($order['is_refunded'] ?? 0) === 1,
            'created_at' => $order['created_at'],
        ];
    }
}