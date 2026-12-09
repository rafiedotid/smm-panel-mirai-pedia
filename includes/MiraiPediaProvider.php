<?php

declare(strict_types=1);

/**
 * Adapter untuk provider default: Mirai Pedia.
 * Endpoint sesuai mirai_pedia.md. Jangan menambah endpoint di luar dokumen.
 */
final class MiraiPediaProvider extends ProviderClient
{
    protected function boot(): void
    {
        parent::boot();
        if ($this->baseUrl === '') {
            $this->baseUrl = 'https://api.mirai-pedia.com';
        }
    }

    public function profile(): array
    {
        $result = $this->post('/account/profile', $this->authParams());
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function getServices(): array
    {
        $result = $this->post('/services', $this->authParams());
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function createOrder(int|string $serviceId, string $target, int $quantity, array $custom = []): array
    {
        $params = $this->authParams([
            'service_id' => (int) $serviceId,
            'target'     => $target,
            'quantity'   => $quantity,
        ]);

        if (!empty($custom['comments'])) {
            $params['comments'] = $custom['comments'];
        }
        if (!empty($custom['username'])) {
            $params['username'] = $custom['username'];
        }

        $result = $this->post('/order/create', $params);
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function orderStatus(string $refId): array
    {
        $result = $this->post('/order/status', $this->authParams(['ref_id' => $refId]));
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function createRefill(string $refId): array
    {
        $result = $this->post('/order/refill/create', $this->authParams(['ref_id' => $refId]));
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function refillStatus(string $refillId): array
    {
        $result = $this->post('/order/refill/status', $this->authParams(['ref_id' => $refillId]));
        $this->assertOk($result);
        return $result['body']['data'] ?? [];
    }

    public function mapStatus(string $status): string
    {
        $map = [
            'pending'     => 'pending',
            'processing'  => 'processing',
            'in_progress' => 'in_progress',
            'inprogress'  => 'in_progress',
            'progress'    => 'in_progress',
            'partial'     => 'partial',
            'completed'   => 'completed',
            'success'     => 'completed',
            'done'        => 'completed',
            'refunded'    => 'canceled',
            'refund'      => 'canceled',
            'canceled'    => 'canceled',
            'cancelled'   => 'canceled',
            'error'       => 'canceled',
            'failed'      => 'canceled',
        ];

        return $map[strtolower(trim((string) $status))] ?? 'in_progress';
    }

    private function authParams(array $extra = []): array
    {
        return array_merge([
            'api_key'    => $this->apiKey,
            'secret_key' => $this->secretKey,
        ], $extra);
    }

    private function assertOk(array $result): void
    {
        $body = $result['body'];

        if ((int) $result['http_code'] >= 400) {
            throw new RuntimeException('Provider HTTP error ' . $result['http_code']);
        }
        if (($body['status'] ?? false) !== true) {
            $message = is_array($body['message'] ?? null)
                ? implode(', ', array_map('strval', $body['message']))
                : (string) ($body['message'] ?? 'Provider request failed');
            $errors = $body['errors'] ?? [];
            if (is_array($errors) && $errors !== []) {
                $message .= ' - ' . implode(', ', array_map('strval', $errors));
            }
            throw new RuntimeException($message);
        }
    }

    public static function resource(): self
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM providers WHERE adapter = \'mirai_pedia\' ORDER BY is_default DESC, id ASC LIMIT 1'
        );
        $stmt->execute();
        $provider = $stmt->fetch();

        if ($provider === false) {
            throw new RuntimeException('Provider Mirai Pedia belum dikonfigurasi.');
        }

        return new self(self::withCredentials($provider));
    }

    private static function withCredentials(array $provider): array
    {
        $creds = providerCredentials((int) $provider['id']);
        $provider['api_key']    = $creds['api_key'];
        $provider['secret_key'] = $creds['secret_key'];
        $provider['api_url']    = $creds['api_url'] ?: $provider['api_url'];
        return $provider;
    }
}