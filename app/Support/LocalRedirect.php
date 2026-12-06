<?php

namespace App\Support;

class LocalRedirect
{
    public static function url(?string $url, string $fallback): string
    {
        if (! $url) {
            return $fallback;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return $fallback;
        }

        if (! isset($parts['host'])) {
            return str_starts_with($url, '/') ? $url : $fallback;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! $appHost || strcasecmp($parts['host'], $appHost) !== 0) {
            return $fallback;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $path.$query;
    }
}
