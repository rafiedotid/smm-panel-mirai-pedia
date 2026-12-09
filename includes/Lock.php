<?php

declare(strict_types=1);

/**
 * File lock sederhana agar cron tidak berjalan double.
 */
final class Lock
{
    private static array $handles = [];

    public static function acquire(string $name, int $timeout = 0): bool
    {
        $file = self::path($name);
        $handle = @fopen($file, 'c');
        if ($handle === false) {
            return false;
        }

        $start = time();
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if ($timeout > 0 && (time() - $start) >= $timeout) {
                fclose($handle);
                return false;
            }
            usleep(200000);
        }

        self::$handles[$name] = $handle;
        return true;
    }

    public static function release(string $name): void
    {
        if (isset(self::$handles[$name])) {
            flock(self::$handles[$name], LOCK_UN);
            fclose(self::$handles[$name]);
            unset(self::$handles[$name]);
        }
    }

    private static function path(string $name): string
    {
        $dir = dirname(__DIR__) . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/lock_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name) . '.lock';
    }
}