<?php

declare(strict_types=1);

require_once __DIR__ . '/PaymentGatewayInterface.php';
require_once __DIR__ . '/DuitkuGateway.php';
require_once __DIR__ . '/PayDisiniGateway.php';
require_once __DIR__ . '/AccountingService.php';

/**
 * Kelola deposit: buat transaksi, proses callback idempotent, cek status.
 */
final class DepositService
{
    private function gateway(string $name): PaymentGatewayInterface
    {
        return match ($name) {
            'duitku'    => new DuitkuGateway(),
            'paydisini' => new PayDisiniGateway(),
            default     => throw new RuntimeException("Gateway '$name' tidak dikenali."),
        };
    }

    public function create(int $userId, float $amount, string $gateway, string $paymentMethod = '', string $type = 'auto', string $accountInfo = ''): array
    {
        if ($amount < 1000) {
            throw new RuntimeException('Minimal deposit adalah Rp 1.000.');
        }

        $gateway = strtolower($gateway);
        $isManual = $type === 'manual' || $gateway === 'manual';

        $uniqueCode = $this->generateUniqueCode($gateway);

        $depositId = $this->insertDeposit($userId, $gateway, $uniqueCode, $amount, $paymentMethod);

        if ($isManual) {
            Database::pdo()->prepare(
                'UPDATE deposits SET raw_response = :raw WHERE id = :id'
            )->execute([':raw' => json_encode(['type' => 'manual', 'account_info' => $accountInfo], JSON_UNESCAPED_UNICODE), ':id' => $depositId]);

            return [
                'id' => $depositId,
                'unique_code' => $uniqueCode,
                'gateway' => $gateway,
                'amount' => $amount,
                'checkout_url' => '',
                'payment_code' => '',
                'va_number' => '',
                'qr_content' => '',
            ];
        }

        $client = $this->gateway($gateway);

        $user = $this->getUser($userId);

        $params = [
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'unique_code' => $uniqueCode,
            'merchant_order_id' => $uniqueCode,
            'email' => $user['email'],
            'phone_number' => '',
            'customer_name' => userDisplayName($user),
        ];

        try {
            $result = $client->createPayment($params);
        } catch (Throwable $e) {
            Database::pdo()->prepare("UPDATE deposits SET status = 'Failed', raw_response = :raw WHERE id = :id")
                ->execute([':raw' => json_encode(['error' => $e->getMessage()]), ':id' => $depositId]);
            throw $e;
        }

        Database::pdo()->prepare(
            'UPDATE deposits SET checkout_url = :url, payment_code = :code, va_number = :va,
                    qr_content = :qr, raw_response = :raw, reference = :ref
             WHERE id = :id'
        )->execute([
            ':url' => $result['checkout_url'] ?? '',
            ':code' => $result['payment_code'] ?? '',
            ':va' => $result['va_number'] ?? '',
            ':qr' => $result['qr_content'] ?? '',
            ':raw' => json_encode($result['raw'] ?? [], JSON_UNESCAPED_UNICODE),
            ':ref' => $result['reference'] ?? '',
            ':id' => $depositId,
        ]);

        return [
            'id' => $depositId,
            'unique_code' => $uniqueCode,
            'gateway' => $gateway,
            'amount' => $amount,
            'checkout_url' => $result['checkout_url'] ?? '',
            'payment_code' => $result['payment_code'] ?? '',
            'va_number' => $result['va_number'] ?? '',
            'qr_content' => $result['qr_content'] ?? '',
        ];
    }

    /**
     * Proses callback. Idempotent: transaksi yang sudah Success tidak dikredit dua kali.
     */
    public function handleCallback(string $gateway, array $input): array
    {
        $gateway = strtolower($gateway);
        $client = $this->gateway($gateway);
        $parsed = $client->validateCallback($input);

        if ($parsed === null) {
            return ['ok' => false, 'error' => 'Invalid signature'];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM deposits WHERE unique_code = :uc FOR UPDATE');
            $stmt->execute([':uc' => $parsed['transaction_id']]);
            $deposit = $stmt->fetch();

            if ($deposit === false) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Deposit tidak ditemukan'];
            }

            if (strtolower($deposit['status']) === 'success') {
                $pdo->rollBack();
                return ['ok' => true, 'already_processed' => true, 'status' => 'Success'];
            }

            // Validasi nominal untuk Duitku (callback membawa amount).
            if ($gateway === 'duitku' && $parsed['amount'] > 0) {
                $expected = (float) $deposit['amount'];
                if (abs($parsed['amount'] - $expected) > 0.01) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Amount mismatch'];
                }
            }

            $status = $parsed['status'];
            $update = ['status' => $status, 'transaction_id' => $parsed['transaction_id']];
            if ($status === 'Success') {
                $update['paid_at'] = date('Y-m-d H:i:s');
                $update['raw_response'] = json_encode($parsed['raw'] ?? []);
            } else {
                $update['raw_response'] = json_encode($parsed['raw'] ?? []);
            }

            $this->updateDeposit((int) $deposit['id'], $update);

            if ($status === 'Success') {
                $acct = new AccountingService();
                $acct->creditDeposit((int) $deposit['user_id'], (float) $deposit['amount'], (int) $deposit['id']);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return ['ok' => true, 'status' => $parsed['status']];
    }

    public function pendingDeposits(): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM deposits WHERE status IN ('Pending') AND created_at < (NOW() - INTERVAL 2 HOUR)"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function cancelExpired(int $id): void
    {
        Database::pdo()->prepare("UPDATE deposits SET status = 'Expired' WHERE id = :id")
            ->execute([':id' => $id]);
    }

    /**
     * User membatalkan deposit sendiri (hanya status Pending).
     */
    public function cancel(int $depositId, int $userId): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id, status FROM deposits WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $depositId, ':uid' => $userId]);
        $dep = $stmt->fetch();
        if ($dep === false) {
            throw new RuntimeException('Deposit tidak ditemukan.');
        }
        if (strtolower($dep['status']) !== 'pending') {
            throw new RuntimeException('Hanya deposit berstatus Pending yang bisa dibatalkan.');
        }
        $pdo->prepare("UPDATE deposits SET status = 'Canceled' WHERE id = :id")
            ->execute([':id' => $depositId]);
    }

    private function insertDeposit(int $userId, string $gateway, string $uniqueCode, float $amount, string $paymentMethod): int
    {
        Database::pdo()->prepare(
            'INSERT INTO deposits (user_id, gateway, unique_code, amount, fee, net_amount, status, payment_method, created_at)
             VALUES (:uid, :gw, :uc, :amount, 0, :net_amount, \'Pending\', :pm, NOW())'
        )->execute([
            ':uid' => $userId, ':gw' => $gateway, ':uc' => $uniqueCode,
            ':amount' => $amount, ':net_amount' => $amount, ':pm' => $paymentMethod,
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    private function generateUniqueCode(string $gateway): string
    {
        $prefix = strtoupper(substr($gateway, 0, 3));
        return $prefix . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    private function getUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT id, name, username, email FROM users WHERE id = :id');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        if ($user === false) {
            throw new RuntimeException('User tidak ditemukan.');
        }
        return $user;
    }

    private function updateDeposit(int $id, array $fields): void
    {
        $set = [];
        $params = [':id' => $id];
        foreach ($fields as $key => $value) {
            $set[] = "$key = :$key";
            $params[":$key"] = $value;
        }
        if ($set === []) {
            return;
        }
        Database::pdo()->prepare(
            'UPDATE deposits SET ' . implode(', ', $set) . ' WHERE id = :id'
        )->execute($params);
    }
}