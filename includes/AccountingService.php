<?php

declare(strict_types=1);

final class AccountingService
{
    public function logMutation(int $userId, string $type, float $amount, string $description, ?string $referenceId = null): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT balance FROM users WHERE id = :id');
        $stmt->execute([':id' => $userId]);
        $balanceAfter = (float) $stmt->fetchColumn();
        $balanceBefore = $balanceAfter - $amount;

        $pdo->prepare(
            'INSERT INTO balance_mutations (user_id, type, amount, balance_before, balance_after, description, reference_id, created_at)
             VALUES (:user_id, :type, :amount, :balance_before, :balance_after, :description, :reference_id, NOW())'
        )->execute([
            ':user_id' => $userId,
            ':type' => $type,
            ':amount' => $amount,
            ':balance_before' => $balanceBefore,
            ':balance_after' => $balanceAfter,
            ':description' => $description,
            ':reference_id' => $referenceId,
        ]);
    }

    public function record(string $type, float $amount, string $description, ?string $referenceId = null): void
    {
        Database::pdo()->prepare(
            'INSERT INTO accounting_ledgers (type, amount, description, reference_id, created_at)
             VALUES (:type, :amount, :description, :reference_id, NOW())'
        )->execute([
            ':type' => $type,
            ':amount' => $amount,
            ':description' => $description,
            ':reference_id' => $referenceId,
        ]);
    }

    public function creditDeposit(int $userId, float $amount, string $depositId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $bonus = $this->calculateDepositBonus($amount, (int) $depositId);

            $pdo->prepare('UPDATE users SET balance = balance + :amount WHERE id = :id')
                ->execute([':amount' => $amount + $bonus, ':id' => $userId]);

            $pdo->prepare(
                'UPDATE deposits SET status = \'Success\', paid_at = NOW() WHERE id = :id'
            )->execute([':id' => $depositId]);

            $this->record('deposit', $amount, 'Deposit #' . $depositId, (string) $depositId);
            $this->logMutation($userId, 'deposit', $amount, 'Deposit #' . $depositId, (string) $depositId);
            if ($bonus > 0) {
                $this->record('deposit_bonus', $bonus, 'Bonus deposit #' . $depositId, (string) $depositId);
                $this->logMutation($userId, 'deposit_bonus', $bonus, 'Bonus deposit #' . $depositId, (string) $depositId);
            }
            $this->creditReferralCommission($userId, $amount);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private function calculateDepositBonus(float $amount, int $depositId): float
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT pm.bonus_levels FROM deposits d
               JOIN payment_methods pm ON pm.code = d.payment_method
              WHERE d.id = :id'
        );
        $stmt->execute([':id' => $depositId]);
        $raw = (string) ($stmt->fetchColumn() ?: '');
        if ($raw === '') {
            return 0.0;
        }
        $levels = json_decode($raw, true);
        if (!is_array($levels)) {
            return 0.0;
        }
        $bonus = 0.0;
        foreach ($levels as $level) {
            $min = (float) ($level['min'] ?? 0);
            $percent = (float) ($level['percent'] ?? 0);
            if ($min > 0 && $percent > 0 && $amount >= $min) {
                $b = round($amount * $percent / 100, 2);
                if ($b > $bonus) {
                    $bonus = $b;
                }
            }
        }
        return $bonus;
    }

    private function creditReferralCommission(int $userId, float $depositAmount): void
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT referred_by FROM affiliates WHERE user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        $affiliate = $stmt->fetch();
        if ($affiliate === false || empty($affiliate['referred_by'])) {
            return;
        }

        $referrerId = (int) $affiliate['referred_by'];

        $percent = (float) setting('affiliate_commission_percent', 10);

        $stmt = $pdo->prepare('SELECT u.user_group_id, g.affiliate_commission_percent FROM users u LEFT JOIN user_groups g ON g.id = u.user_group_id WHERE u.id = :id');
        $stmt->execute([':id' => $referrerId]);
        $row = $stmt->fetch();
        if ($row !== false && $row['affiliate_commission_percent'] !== null) {
            $percent = (float) $row['affiliate_commission_percent'];
        }

        if ($percent <= 0) {
            return;
        }

        $commission = round($depositAmount * $percent / 100, 2);
        if ($commission <= 0) {
            return;
        }

        $pdo->prepare('UPDATE affiliates SET commission_earned = commission_earned + :c WHERE user_id = :rid')
            ->execute([':c' => $commission, ':rid' => $referrerId]);

        $this->record('affiliate_commission', $commission, 'Komisi afiliasi untuk user #' . $referrerId, (string) $userId);
        $this->logMutation($referrerId, 'affiliate_commission', $commission, 'Komisi afiliasi dari user #' . $userId, (string) $userId);
    }

    public function refundOrder(int $orderId, int $userId, float $amount, string $orderStatus = 'canceled'): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Kunci row order utk cegah double refund (konkurensi cron/admin/API).
            $stmt = $pdo->prepare('SELECT is_refunded, status, price, provider_cost FROM orders WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $orderId]);
            $row = $stmt->fetch();
            if ($row === false) {
                $pdo->rollBack();
                throw new RuntimeException('Order tidak ditemukan.');
            }
            if ((int) $row['is_refunded'] === 1) {
                throw new RuntimeException('Order sudah direfund. Refund ganda tidak diizinkan.');
            }

            $pdo->prepare('UPDATE users SET balance = balance + :amount WHERE id = :id')
                ->execute([':amount' => $amount, ':id' => $userId]);

            $pdo->prepare('UPDATE orders SET status = :status, is_refunded = 1, updated_at = NOW() WHERE id = :id')
                ->execute([':status' => $orderStatus, ':id' => $orderId]);

            $this->record('refund', $amount, 'Refund order #' . $orderId, (string) $orderId);
            
            // --- LOGIC KOREKSI PROVIDER COST ---
            $price = (float) $row['price'];
            $cost = (float) $row['provider_cost'];
            if ($price > 0 && $amount > 0) {
                // Hitung proporsi refund terhadap harga asli untuk mengembalikan provider_cost proporsional
                $costReversal = round($cost * ($amount / $price), 2);
                if ($costReversal > 0) {
                    // Record sebagai 'provider_cost' dengan nominal POSITIF (menutupi angka minus saat order dibuat)
                    $this->record('provider_cost', $costReversal, 'Koreksi refund modal provider order #' . $orderId, (string) $orderId);
                }
            }

            $this->logMutation($userId, 'refund', $amount, 'Refund order #' . $orderId, (string) $orderId);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function summary(?string $start = null, ?string $end = null): array
    {
        $whereLedger = '';
        $whereOrder = '';
        $params = [];
        if ($start !== null && $end !== null) {
            $whereLedger = ' AND created_at >= :start AND created_at <= :end';
            $whereOrder = ' AND created_at >= :start AND created_at <= :end';
            $params = [':start' => $start, ':end' => $end];
        }

        // 1. Ambil total Deposit dari ledger
        $stmt = Database::pdo()->prepare(
            'SELECT type, SUM(amount) AS total
             FROM accounting_ledgers WHERE 1 = 1' . $whereLedger . '
             GROUP BY type'
        );
        $stmt->execute($params);

        $summary = ['deposit' => 0, 'order_revenue' => 0, 'provider_cost' => 0, 'refund' => 0, 'gross_profit' => 0];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['type'] === 'deposit') {
                $summary['deposit'] = abs((float) $row['total']);
            }
        }

        // 2. Hitung statistik Order secara cerdas langsung dari tabel orders agar profit akurat 100%
        $stmtOrder = Database::pdo()->prepare(
            'SELECT status, price, provider_cost, quantity, remains, is_refunded
             FROM orders WHERE 1 = 1' . $whereOrder
        );
        $stmtOrder->execute($params);

        $totalRevenue = 0.0;
        $realizedCost = 0.0;
        $totalRefund = 0.0;

        foreach ($stmtOrder->fetchAll() as $o) {
            $p = (float) $o['price'];
            $c = (float) $o['provider_cost'];
            $st = $o['status'];
            
            $totalRevenue += $p; // Catat uang kotor masuk

            if ($st === 'canceled') {
                // Keuntungan 0, Cost 0. Dianggap total_refund = harga asli.
                $totalRefund += $p; 
            } elseif ($st === 'partial') {
                $qty = max(1, (int) $o['quantity']);
                $rem = min(max(0, (int) $o['remains']), $qty);
                $delivered = $qty - $rem;
                
                $partialRev = round($p * $delivered / $qty, 2);
                $partialCost = round($c * $delivered / $qty, 2);
                
                $totalRefund += ($p - $partialRev);
                $realizedCost += $partialCost;
            } else {
                // Status berhasil / proses normal
                $realizedCost += $c;
            }
        }

        $summary['order_revenue'] = $totalRevenue;
        $summary['provider_cost'] = $realizedCost;
        $summary['refund'] = $totalRefund;
        
        // Laba Kotor (Profit) = Uang Masuk Kotor - Modal Eksekusi - Nominal Refund
        $summary['gross_profit'] = $totalRevenue - $realizedCost - $totalRefund;

        return $summary;
    }
}