<?php

declare(strict_types=1);

final class ApiAuth
{
    public static function authenticate(): array
    {
        $key = self::extractKey();

        if ($key === null || $key === '') {
            ApiResponse::unauthorized();
        }

        $stmt = Database::pdo()->prepare(
            'SELECT k.id AS api_key_id, k.api_key, k.user_id,
                    u.username, u.email, u.balance, u.status AS user_status
               FROM api_keys k
               JOIN users u ON u.id = k.user_id
              WHERE k.api_key = :key AND k.status = \'active\'
              LIMIT 1'
        );
        $stmt->execute([':key' => $key]);
        $user = $stmt->fetch();

        if ($user === false) {
            ApiResponse::unauthorized();
        }

        if ((int) $user['user_status'] !== 1) {
            ApiResponse::unauthorized('Account is not active');
        }

        self::enforceRateLimit((int) $user['api_key_id']);
        self::touchLastUsed((int) $user['api_key_id']);

        return $user;
    }

    private static function extractKey(): ?string
    {
        $authorization = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($authorization !== '') {
            if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $m)) {
                return trim($m[1]);
            }
        }

        $header = $_SERVER['HTTP_X_API_KEY'] ?? null;
        if (is_string($header) && $header !== '') {
            return trim($header);
        }

        if (isset($_GET['api_key']) && is_string($_GET['api_key'])) {
            return trim($_GET['api_key']);
        }

        if (isset($_POST['api_key']) && is_string($_POST['api_key'])) {
            return trim($_POST['api_key']);
        }

        if (isset($_GET['key']) && is_string($_GET['key'])) {
            return trim($_GET['key']);
        }

        if (isset($_POST['key']) && is_string($_POST['key'])) {
            return trim($_POST['key']);
        }

        return null;
    }

    private static function enforceRateLimit(int $apiKeyId): void
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $limit  = (int) $config['app']['api_rate_limit'];
        $window = (int) $config['app']['api_rate_window'];

        $pdo = Database::pdo();

        $pdo->prepare(
            'INSERT INTO api_requests (api_key_id, ip_address, created_at)
             VALUES (:key_id, :ip, NOW())'
        )->execute([
            ':key_id' => $apiKeyId,
            ':ip'     => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total
               FROM api_requests
              WHERE api_key_id = :key_id
                AND created_at >= (NOW() - INTERVAL :window SECOND)'
        );
        $stmt->execute([':key_id' => $apiKeyId, ':window' => $window]);
        $total = (int) $stmt->fetch()['total'];

        if ($total > $limit) {
            ApiResponse::error('Rate limit exceeded', [], 429);
        }
    }

    private static function touchLastUsed(int $apiKeyId): void
    {
        Database::pdo()->prepare(
            'UPDATE api_keys SET last_used_at = NOW() WHERE id = :id'
        )->execute([':id' => $apiKeyId]);
    }
}
