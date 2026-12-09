<?php

declare(strict_types=1);

interface PaymentGatewayInterface
{
    /**
     * Buat transaksi pembayaran baru.
     * @return array{reference: string, checkout_url: string, payment_code: string, va_number: string, raw: array}
     */
    public function createPayment(array $params): array;

    /**
     * Validasi callback dari gateway (signature + key).
     * @return array{status: string, transaction_id: string, amount: float, raw: array}|null
     */
    public function validateCallback(array $input): ?array;
}