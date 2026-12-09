<?php

declare(strict_types=1);


final class DuitkuGateway implements PaymentGatewayInterface
{
    private array $config;

    public function __construct()
    {
        $config = require dirname(__DIR__) . '/config/config.php';
        $raw = $config['payment']['duitku'] ?? [];
        $this->config = [
            'merchant_code' => (string) setting('duitku_merchant_code', $raw['merchant_code'] ?? ''),
            'api_key'       => (string) setting('duitku_api_key', $raw['api_key'] ?? ''),
            'env'           => (string) setting('duitku_env', $raw['env'] ?? 'sandbox'),
            'sandbox_url'   => $raw['sandbox_url'] ?? 'https://sandbox.duitku.com/webapi/api',
            'prod_url'      => $raw['prod_url'] ?? 'https://passport.duitku.com/webapi/api',
        ];
    }

    private function baseUrl(): string
    {
        return ($this->config['env'] ?? 'sandbox') === 'production'
            ? $this->config['prod_url']
            : $this->config['sandbox_url'];
    }

    private function signature(string $stringToSign): string
    {
        return md5($stringToSign . (string) $this->config['api_key']);
    }

    public function createPayment(array $params): array
    {
        $merchantCode = (string) $this->config['merchant_code'];
        $merchantOrderId = (string) ($params['merchant_order_id'] ?? '');
        $amount = (int) round((float) ($params['amount'] ?? 0));

        $payload = [
            'merchantCode'    => $merchantCode,
            'paymentAmount'   => $amount,
            'paymentMethod'   => (string) ($params['payment_method'] ?? 'BC'),
            'merchantOrderId' => $merchantOrderId,
            'productDetails'  => (string) ($params['product_details'] ?? 'Pembayaran Saldo'),
            'email'           => (string) ($params['email'] ?? ''),
            'phoneNumber'     => (string) ($params['phone_number'] ?? ''),
            'customerVaName'  => (string) ($params['customer_name'] ?? 'Member'),
            'callbackUrl'     => rtrim((string) setting('app_url', config('app.url', '')), '/') . '/callbacks/duitku.php',
            'returnUrl'       => rtrim((string) setting('app_url', config('app.url', '')), '/') . '/user/deposit.php?status=return',
            'expiryPeriod'    => (int) ($params['expiry_period'] ?? 60),
            'signature'       => $this->signature($merchantCode . $merchantOrderId . $amount),
        ];

        $result = $this->postJson($this->baseUrl() . '/merchant/v2/inquiry', $payload);

        if (($result['statusCode'] ?? '') !== '00') {
    $pesanAsli = $result['statusMessage'] ?? 'Tidak ada pesan spesifik.';
    $detailRaw = json_encode($result);
    throw new RuntimeException("Duitku Error: {$pesanAsli} | Detail: {$detailRaw}");
}

        return [
            'reference'    => (string) ($result['reference'] ?? ''),
            'checkout_url' => (string) ($result['paymentUrl'] ?? ''),
            'payment_code' => (string) ($result['vaNumber'] ?? ''),
            'va_number'    => (string) ($result['vaNumber'] ?? ''),
            'raw'          => $result,
        ];
    }

    public function validateCallback(array $input): ?array
    {
        $merchantCode = (string) ($input['merchantCode'] ?? '');
        $amount       = (string) ($input['amount'] ?? '0');
        $merchantOrderId = (string) ($input['merchantOrderId'] ?? '');
        $resultCode   = (string) ($input['resultCode'] ?? '');
        $reference    = (string) ($input['reference'] ?? '');
        $signature    = (string) ($input['signature'] ?? '');

        if ($merchantCode !== (string) $this->config['merchant_code']) {
            return null;
        }

        $expected = $this->signature($merchantCode . $amount . $merchantOrderId);
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $status = match ($resultCode) {
            '00' => 'Success',
            '01' => 'Failed',
            default => 'Pending',
        };

        return [
            'status' => $status,
            'transaction_id' => $merchantOrderId,
            'amount' => (float) $amount,
            'raw' => [
                'reference' => $reference,
                'resultCode' => $resultCode,
                'merchantCode' => $merchantCode,
            ],
        ];
    }

    public function checkStatus(string $merchantOrderId): array
    {
        $payload = [
            'merchantCode' => (string) $this->config['merchant_code'],
            'merchantOrderId' => $merchantOrderId,
            'signature' => $this->signature((string) $this->config['merchant_code'] . $merchantOrderId),
        ];
        return $this->postJson($this->baseUrl() . '/merchant/transactionStatus', $payload);
    }

    private function postJson(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Duitku network error: ' . $error);
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Response Duitku tidak valid.');
        }

        return $decoded;
    }
}

/**
 * Helper pendek untuk membaca config session/shared di luar scope bootstrap.
 */
function config(string $key, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__) . '/config/config.php';
    }
    $segments = explode('.', $key);
    $value = $config;
    foreach ($segments as $segment) {
        if (is_array($value) && array_key_exists($segment, $value)) {
            $value = $value[$segment];
        } else {
            return $default;
        }
    }
    return $value;
}