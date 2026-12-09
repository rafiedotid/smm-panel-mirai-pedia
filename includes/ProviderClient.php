<?php

declare(strict_types=1);

abstract class ProviderClient
{
    protected array $config;
    protected string $baseUrl;
    protected string $apiKey;
    protected string $secretKey;

    final public function __construct(protected array $provider)
    {
        $creds = providerCredentials((int) $this->provider['id']);

        $this->baseUrl   = rtrim((string) ($this->provider['api_url'] ?? ''), '/');
        $this->apiKey    = $creds['api_key'] ?? '';
        $this->secretKey = $creds['secret_key'] ?? '';
        $this->config    = require dirname(__DIR__) . '/config/config.php';
        $this->config    = $this->config['provider'][$this->provider['adapter']] ?? [];

        $this->boot();
    }

    protected function boot(): void
    {
    }

    abstract public function getServices(): array;

    abstract public function createOrder(int|string $serviceId, string $target, int $quantity, array $custom = []): array;

    abstract public function orderStatus(string $refId): array;

    abstract public function createRefill(string $refId): array;

    abstract public function refillStatus(string $refillId): array;

    abstract public function profile(): array;

    /**
     * Normalisasi status provider ke status internal panel.
     */
    abstract public function mapStatus(string $status): string;

    protected function post(string $endpoint, array $params, string $contentType = 'form'): array
    {
        $timeout = (int) ($this->config['timeout'] ?? 30);

        $headers = [];
        $postFields = $params;

        if ($contentType === 'json') {
            $headers[] = 'Content-Type: application/json';
            $postFields = json_encode($params, JSON_UNESCAPED_SLASHES);
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $postFields = http_build_query($params);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->baseUrl . '/' . ltrim($endpoint, '/'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Provider network error: ' . $curlError);
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Provider returned invalid JSON response');
        }

        return ['http_code' => $httpCode, 'body' => $decoded];
    }

    public static function resource(): self
    {
        throw new RuntimeException('Not implemented');
    }
}