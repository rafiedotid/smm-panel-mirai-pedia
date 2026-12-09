<?php

declare(strict_types=1);

/**
 * Bantu generate meta SEO konsisten untuk halaman publik.
 */
final class SeoService
{
    public static function description(string $text, int $max = 160): string
    {
        $text = trim((string) $text);
        $text = preg_replace('/\s+/', ' ', $text) ?? '';
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }
        return $text;
    }

    public static function canonical(string $path): string
    {
        $base = rtrim((string) setting('app_url', ''), '/');
        return $base !== '' ? $base . '/' . ltrim($path, '/') : $path;
    }
}
