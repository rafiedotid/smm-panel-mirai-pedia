<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/ProviderClient.php';
require dirname(__DIR__) . '/includes/MiraiPediaProvider.php';
require dirname(__DIR__) . '/includes/ProviderService.php';
require dirname(__DIR__) . '/includes/AccountingService.php';
require dirname(__DIR__) . '/includes/OrderService.php';
require dirname(__DIR__) . '/includes/DepositService.php';
require dirname(__DIR__) . '/includes/Lock.php';

$job = $argv[1] ?? ($_GET['job'] ?? (PHP_SAPI === 'cli' ? 'all' : ''));

if (PHP_SAPI !== 'cli' && ($_GET['key'] ?? '') !== trim((string) setting('cron_key', ''))) {
    http_response_code(403);
    exit('Forbidden');
}

if (!Lock::acquire('cron_' . $job, 300)) {
    exit("Lock aktif, skip.\n");
}

switch ($job) {
    case 'sync':
    case 'services':
        $providerService = new ProviderService();
        $stmt = Database::pdo()->query('SELECT id FROM providers WHERE status = 1');
        foreach ($stmt->fetchAll() as $p) {
            try {
                $c = MiraiPediaProvider::resource();
                $count = $providerService->syncServices($c, (int) $p['id']);
                echo "Sync {$p['id']}: $count layanan\n";
            } catch (Throwable $e) {
                echo "Sync {$p['id']} gagal: " . $e->getMessage() . "\n";
            }
        }
        break;

    case 'orders':
        $pdo = Database::pdo();
        $service = new OrderService();
        $stmt = $pdo->query("SELECT id FROM orders WHERE status IN ('pending','processing','in_progress','partial') AND provider_ref_id IS NOT NULL LIMIT 200");
        foreach ($stmt->fetchAll() as $o) {
            try {
                $service->refreshOrder((int) $o['id']);
            } catch (Throwable $e) {
                error_log('Order cron #' . $o['id'] . ': ' . $e->getMessage());
            }
        }
        echo "Orders refreshed\n";
        break;

    case 'refills':
        $pdo = Database::pdo();
        $stmt = $pdo->query("SELECT id FROM refills WHERE status IN ('pending') LIMIT 200");
        foreach ($stmt->fetchAll() as $r) {
            try {
                $refill = $pdo->prepare('SELECT o.provider_id FROM refills r JOIN orders o ON o.id = r.order_id WHERE r.id = :id');
                $refill->execute([':id' => $r['id']]);
                $row = $refill->fetch();
                if ($row === false) continue;

                $cursor = $pdo->prepare('SELECT * FROM refills WHERE id = :id');
                $cursor->execute([':id' => $r['id']]);
                $x = $cursor->fetch();

                $provider = $pdo->prepare('SELECT * FROM providers WHERE id = :id AND status = 1');
                $provider->execute([':id' => $row['provider_id']]);
                $p = $provider->fetch();
                if ($p === false) continue;

                $creds = providerCredentials((int) $p['id']);
                $p['api_key'] = $creds['api_key'];
                $p['secret_key'] = $creds['secret_key'];

                $adapter = new MiraiPediaProvider($p);
                $data = $adapter->refillStatus((string) $x['provider_refill_id']);
                $status = isset($data['status']) ? $adapter->mapStatus((string) $data['status']) : 'pending';

                $pdo->prepare('UPDATE refills SET status = :status, updated_at = NOW() WHERE id = :id')
                    ->execute([':status' => $status, ':id' => $r['id']]);
            } catch (Throwable $e) {
                error_log('Refill cron: ' . $e->getMessage());
            }
        }
        echo "Refills updated\n";
        break;

    case 'monitor':
        $providerService = new ProviderService();
        $stmt = Database::pdo()->query('SELECT id FROM providers WHERE status = 1');
        foreach ($stmt->fetchAll() as $p) {
            try {
                $c = MiraiPediaProvider::resource();
                $profile = $providerService->syncProfile($c, (int) $p['id']);
                echo "Monitor {$p['id']}: " . ($profile['error'] ?? 'OK') . "\n";
            } catch (Throwable $e) {
                echo "Monitor {$p['id']}: " . $e->getMessage() . "\n";
            }
        }
        break;

    case 'payments':
        $deposit = new DepositService();
        foreach ($deposit->pendingDeposits() as $dep) {
            $deposit->cancelExpired((int) $dep['id']);
        }
        echo "Pending payments maintenance done\n";
        break;

    case 'cleanup':
        // Tabel log/histori bertambah terus tanpa batas kalau tidak pernah
        // dibersihkan. api_requests khususnya diisi 1 baris di SETIAP
        // panggilan API (dipakai untuk rate limit jangka pendek), jadi bisa
        // membengkak sangat cepat di panel yang aktif dipakai reseller.
        // Jadwalkan job ini harian lewat cron server (mis. jam 3 pagi).
        $pdo = Database::pdo();
        $deleted = [];

        // Hanya perlu beberapa hari terakhir untuk rate limiting; window
        // aktual diatur di config app.api_rate_window (detik).
        $deleted['api_requests'] = $pdo->exec(
            "DELETE FROM api_requests WHERE created_at < (NOW() - INTERVAL 3 DAY)"
        );
        $deleted['provider_sync_logs'] = $pdo->exec(
            "DELETE FROM provider_sync_logs WHERE created_at < (NOW() - INTERVAL 90 DAY)"
        );
        $deleted['admin_logs'] = $pdo->exec(
            "DELETE FROM admin_logs WHERE created_at < (NOW() - INTERVAL 180 DAY)"
        );
        $deleted['user_logs'] = $pdo->exec(
            "DELETE FROM user_logs WHERE created_at < (NOW() - INTERVAL 180 DAY)"
        );

        foreach ($deleted as $table => $n) {
            echo "Cleanup $table: $n baris dihapus\n";
        }
        break;

    default:
        echo "Usage: php cron/cron.php {sync|orders|refills|monitor|payments|cleanup}\n";
}

Lock::release('cron_' . $job);