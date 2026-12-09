<?php

declare(strict_types=1);

/**
 * Sinkronisasi service dari provider ke database lokal.
 */
final class ProviderService
{
    public function syncServices(ProviderClient $client, int $providerId): int
    {
        $pdo = Database::pdo();
        $provider = $this->getProviderRow($providerId);

        try {
            $services = $client->getServices();
        } catch (Throwable $e) {
            $this->logSync($providerId, 'sync_services', 'error', $e->getMessage());
            throw $e;
        }

        if (!is_array($services)) {
            $this->logSync($providerId, 'sync_services', 'error', 'Provider tidak mengembalikan daftar layanan.');
            throw new RuntimeException('Provider tidak mengembalikan daftar layanan.');
        }

        $count = 0;

        foreach ($services as $svc) {
            $providerServiceId = (string) ($svc['id'] ?? '');
            if ($providerServiceId === '') {
                continue;
            }

            $categoryId = $this->syncCategory((string) ($svc['category'] ?? 'Uncategorized'));

            $name        = (string) ($svc['name'] ?? '');
            $providerPrice = (float) ($svc['price'] ?? 0);
            $min         = (int) ($svc['min'] ?? 0);
            $max         = (int) ($svc['max'] ?? 0);
            $refill      = isset($svc['refill']) ? (int) ((bool) $svc['refill']) : 0;
            $cancel      = isset($svc['cancel']) ? (int) ((bool) $svc['cancel']) : 0;
            $refillDays  = (int) ($svc['refill_days'] ?? 0);
            $description = (string) ($svc['description'] ?? '');
            $type        = (string) ($svc['type'] ?? 'primary');
            $priceUnit   = strtolower(trim($type)) === 'package' ? 1 : 1000;

            $existing = $this->findService($providerId, $providerServiceId);

            if ($existing !== false) {
                $pdo->prepare(
                    'UPDATE services SET category_id = :cid, type = :type, name = :name,
                            price = :price, provider_price = :pp, price_unit = :pu, min = :min, max = :max,
                            refill = :refill, cancel = :cancel, refill_days = :rd,
                            description = :desc, status = 1, updated_at = NOW()
                      WHERE id = :id'
                )->execute([
                    ':cid' => $categoryId, ':type' => $type, ':name' => $name,
                    ':price' => $this->suggestRetailPrice($providerPrice),
                    ':pp' => $providerPrice, ':pu' => $priceUnit, ':min' => $min, ':max' => $max,
                    ':refill' => $refill, ':cancel' => $cancel, ':rd' => $refillDays,
                    ':desc' => $description, ':id' => $existing['id'],
                ]);
            } else {
                $pdo->prepare(
                    'INSERT INTO services
                        (provider_id, provider_service_id, category_id, type, name,
                         price, provider_price, price_unit, min, max, refill, cancel, refill_days, description, status)
                     VALUES
                        (:pid, :psid, :cid, :type, :name,
                         :price, :pp, :pu, :min, :max, :refill, :cancel, :rd, :desc, 1)'
                )->execute([
                    ':pid' => $providerId, ':psid' => $providerServiceId, ':cid' => $categoryId,
                    ':type' => $type, ':name' => $name,
                    ':price' => $this->suggestRetailPrice($providerPrice),
                    ':pp' => $providerPrice, ':pu' => $priceUnit, ':min' => $min, ':max' => $max,
                    ':refill' => $refill, ':cancel' => $cancel, ':rd' => $refillDays, ':desc' => $description,
                ]);
            }

            $count++;
        }

        // Nonaktifkan layanan yang tidak lagi ada di provider
        $syncedProviderIds = [];
        foreach ($services as $svc) {
            $psid = (string) ($svc['id'] ?? '');
            if ($psid !== '') {
                $syncedProviderIds[] = $psid;
            }
        }
        if ($syncedProviderIds !== []) {
            $placeholders = [];
            $params = [':pid' => $providerId];
            foreach ($syncedProviderIds as $i => $psid) {
                $key = ':sid' . $i;
                $placeholders[] = $key;
                $params[$key] = $psid;
            }
            $pdo->prepare(
                "UPDATE services SET status = 0
                 WHERE provider_id = :pid
                   AND status = 1
                   AND provider_service_id NOT IN (" . implode(',', $placeholders) . ")"
            )->execute($params);
        }

        $this->logSync($providerId, 'sync_services', 'success', "Selaras $count layanan.");
        $pdo->prepare('UPDATE providers SET last_sync_at = NOW() WHERE id = :id')
            ->execute([':id' => $providerId]);

        return $count;
    }

    public function getProviderRow(int $providerId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM providers WHERE id = :id');
        $stmt->execute([':id' => $providerId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : [];
    }

    public function logSync(int $providerId, string $action, string $status, string $message): void
    {
        Database::pdo()->prepare(
            'INSERT INTO provider_sync_logs (provider_id, action, status, message, created_at)
             VALUES (:pid, :action, :status, :message, NOW())'
        )->execute([
            ':pid' => $providerId, ':action' => $action, ':status' => $status, ':message' => substr($message, 0, 2000),
        ]);
    }

    public function syncProfile(ProviderClient $client, int $providerId): array
    {
        try {
            $profile = $client->profile();
            return $profile;
        } catch (Throwable $e) {
            $this->logSync($providerId, 'monitor', 'error', $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }

    private function syncCategory(string $categoryName): ?int
    {
        $slug = $this->slugify($categoryName);
        if ($slug === '') {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT id FROM categories WHERE slug = :slug');
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch();

        if ($row !== false) {
            return (int) $row['id'];
        }

        Database::pdo()->prepare(
            'INSERT INTO categories (name, slug, status, sort) VALUES (:name, :slug, 1, 0)'
        )->execute([':name' => mb_substr($categoryName, 0, 150), ':slug' => $slug]);

        return (int) Database::pdo()->lastInsertId();
    }

    private function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        return trim($value, '-');
    }

    private function findService(int $providerId, string $providerServiceId): array|false
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM services WHERE provider_id = :pid AND provider_service_id = :psid'
        );
        $stmt->execute([':pid' => $providerId, ':psid' => $providerServiceId]);
        return $stmt->fetch();
    }

    /**
     * Harga jual awal = harga provider + margin default 5%.
     * Admin dapat mengubahnya kemudian (setting default_margin).
     */
    private function suggestRetailPrice(float $providerPrice): float
    {
        $margin = (float) setting('default_margin', 5);
        return round($providerPrice * (1 + $margin / 100), 2);
    }
}