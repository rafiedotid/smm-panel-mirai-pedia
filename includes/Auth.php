<?php

declare(strict_types=1);

final class Auth
{
    private const SESSION_KEY = 'smm_user_id';

    public static function init(): void
    {
        $config = require dirname(__DIR__) . '/config/config.php';
        $session = $config['session'];

        session_set_cookie_params([
            'lifetime' => (int) $session['lifetime'],
            'path'     => '/',
            'httponly' => $session['cookie_httponly'],
            'secure'   => $session['cookie_secure'],
            'samesite' => $session['cookie_samesite'],
        ]);
        session_name('SMMSESSION');
        session_start();

        if (isset($_SESSION['remembered_login']) === false && isset($_SESSION['last_active'])) {
            if (time() - (int) $_SESSION['last_active'] > (int) $session['lifetime']) {
                self::logout();
            }
        }
        $_SESSION['last_active'] = time();
    }

    public static function attempt(string $usernameOrEmail, string $password): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM users WHERE (username = :uname OR email = :email) LIMIT 1'
        );
        $stmt->execute([':uname' => $usernameOrEmail, ':email' => $usernameOrEmail]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        if ((int) $user['status'] !== 1) {
            return false;
        }

        self::setSession($user);
        return true;
    }

    private static function setSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = (int) $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['remembered_login'] = true;
    }

    public static function user(): ?array
    {
        if (!isset($_SESSION[self::SESSION_KEY])) {
            return null;
        }

        static $cache = null;
        $id = (int) $_SESSION[self::SESSION_KEY];
        if ($cache !== null && (int) $cache['id'] === $id) {
            return $cache;
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $cache = $stmt->fetch();
        return $cache !== false ? $cache : null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user !== null ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return self::check() && ($_SESSION['user_role'] ?? '') === 'admin';
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            redirect('/auth/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
    }

    public static function requireAdmin(): void
    {
        if (!self::check()) {
            redirect('/auth/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
        if (!self::isAdmin()) {
            http_response_code(403);
            exit('Forbidden');
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function checkRateLimit(string $key, int $maxAttempts = 5, int $windowSeconds = 300): bool
    {
        $hits = $_SESSION['login_attempts'][$key] ?? [];
        $hits = array_filter($hits, fn (int $t) => $t > time() - $windowSeconds);
        if (count($hits) >= $maxAttempts) {
            return false;
        }
        $_SESSION['login_attempts'][$key] = array_merge($hits, [time()]);
        return true;
    }

    public static function lockoutSeconds(string $key, int $windowSeconds = 300): int
    {
        $hits = $_SESSION['login_attempts'][$key] ?? [];
        $newest = max(array_filter($hits, fn (int $t) => $t > time() - $windowSeconds));
        return max(0, $newest + $windowSeconds - time());
    }

    public static function clearAttempts(string $key): void
    {
        unset($_SESSION['login_attempts'][$key]);
    }
}