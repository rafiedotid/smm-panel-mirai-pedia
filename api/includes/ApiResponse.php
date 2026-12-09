<?php

declare(strict_types=1);

final class ApiResponse
{
    public static function json(array $payload, int $httpCode = 200): never
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok(array $data = [], string $message = ''): never
    {
        $payload = ['status' => true];
        if ($message !== '') {
            $payload['message'] = $message;
        }
        if ($data !== []) {
            $payload['data'] = $data;
        }
        self::json($payload);
    }

    public static function error(string $message, array $errors = [], int $httpCode = 400): never
    {
        $payload = [
            'status'  => false,
            'message' => $message,
        ];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        self::json($payload, $httpCode);
    }

    public static function unauthorized(string $message = 'Invalid or missing API key'): never
    {
        self::error($message, [], 401);
    }
}
