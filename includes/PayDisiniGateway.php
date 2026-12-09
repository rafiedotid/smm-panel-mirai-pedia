<?php

declare(strict_types=1);

/**
 * PayDisini gateway — mengikuti paydisini.md (signature MD5). JANGAN ubah.
 */
final class PayDisiniGateway implements PaymentGatewayInterface
{
    private array $config;

    public function __construct()
    {
        $config = require dirname(__DIR__) . '/config/config.php';
        $raw = $config['payment']['paydisini'] ?? [];
        $this->config = [
            'api_key' => (string) setting('paydisini_api_key', $raw['api_key'] ?? ''),
            'api_url' => $raw['api_url'] ?? 'https://api.paydisini.co.id/v1/',
            'timeout' => (int) ($raw['timeout'] ?? 30),
        ];
    }

    public function createPayment(array $params): array
    {
        $key        = (string) $this->config['api_key'];
        $uniqueCode = (string) ($params['unique_code'] ?? '');
        $service    = (string) ($params['payment_method'] ?? '11');
        $amount     = (string) ((int) round((float) ($params['amount'] ?? 0)));
        $validTime  = '1800';

        $post = [
            'key'            => $key,
            'request'        => 'new',
            'unique_code'    => $uniqueCode,
            'service'        => $service,
            'amount'         => $amount,
            'note'           => 'Pembayaran saldo ' . $uniqueCode,
            'valid_time'     => $validTime,
            'type_fee'       => '2',
            'payment_guide'  => 'TRUE',
            'callback_count' => '3',
            'return_url'     => rtrim((string) setting('app_url', ''), '/') . '/user/deposit.php?status=return',
            'signature'      => md5($key . $uniqueCode . $service . $amount . $validTime . 'NewTransaction'),
        ];

        $result = $this->post($post);

        if (($result['success'] ?? false) !== true) {
            throw new RuntimeException((string) ($result['msg'] ?? 'Gagal membuat transaksi PayDisini.'));
        }

        $data = $result['data'] ?? [];

        return [
            'reference'    => (string) ($data['pay_id'] ?? ''),
            'checkout_url' => (string) ($data['checkout_url'] ?? $data['checkout_url_v2'] ?? ''),
            'payment_code' => (string) ($data['payment_code'] ?? ''),  // retail
            'va_number'    => (string) ($data['virtual_account'] ?? ''),
            'qr_content'   => (string) ($data['qr_content'] ?? ''),
            'raw'          => $data,
        ];
    }

    public function validateCallback(array $input): ?array
    {
        $key = (string) $this->config['api_key'];
        $receivedKey = (string) ($input['key'] ?? '');
        $uniqueCode  = (string) ($input['unique_code'] ?? '');
        $payId       = (string) ($input['pay_id'] ?? '');
        $status      = (string) ($input['status'] ?? '');
        $signature   = (string) ($input['signature'] ?? '');

        if ($receivedKey !== $key) {
            return null;
        }

        $expected = md5($key . $uniqueCode . 'CallbackStatus');
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        return [
            'status' => $status,
            'transaction_id' => $uniqueCode,
            'amount' => 0.0,
            'raw' => ['pay_id' => $payId, 'unique_code' => $uniqueCode],
        ];
    }

    public function checkStatus(string $uniqueCode): array
    {
        $key = (string) $this->config['api_key'];
        $post = [
            'key'         => $key,
            'request'     => 'status',
            'unique_code' => $uniqueCode,
            'signature'   => md5($key . $uniqueCode . 'StatusTransaction'),
        ];
        return $this->post($post);
    }

    public function paymentChannels(): array
    {
        $key = (string) $this->config['api_key'];
        $post = [
            'key'       => $key,
            'request'   => 'payment_channel',
            'signature' => md5($key . 'PaymentChannel'),
        ];
        return $this->post($post);
    }

    private function post(array $post): array
    {
        $url = (string) ($this->config['api_url'] ?? 'https://api.paydisini.co.id/v1/');
        $timeout = (int) ($this->config['timeout'] ?? 30);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('PayDisini network error: ' . $error);
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Response PayDisini tidak valid.');
        }

        return $decoded;
    }
}