<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceAppUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_root_url') || ! config('app.url')) {
            return $next($request);
        }

        if ($request->hasSession()) {
            $previous = $request->session()->previousUrl();

            if (is_string($previous) && $previous !== '') {
                $request->session()->setPreviousUrl($this->normalize($previous));
            }

            $intended = $request->session()->get('url.intended');

            if (is_string($intended) && $intended !== '') {
                $request->session()->put('url.intended', $this->normalize($intended));
            }
        }

        $referer = $request->headers->get('referer');

        if (is_string($referer) && $referer !== '') {
            $request->headers->set('referer', $this->normalize($referer));
        }

        return $next($request);
    }

    private function normalize(string $url): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $appParts = parse_url($appUrl);
        $parts = parse_url($url);

        if ($appParts === false || $parts === false) {
            return $url;
        }

        $appHost = $appParts['host'] ?? null;
        $host = $parts['host'] ?? null;

        if ($host !== null && ($appHost === null || strcasecmp($host, $appHost) !== 0)) {
            return $url;
        }

        $origin = ($appParts['scheme'] ?? 'https').'://'.($appParts['host'] ?? '');
        if (isset($appParts['port'])) {
            $origin .= ':'.$appParts['port'];
        }

        $appPath = rtrim($appParts['path'] ?? '', '/');
        $path = $parts['path'] ?? '/';

        if ($appPath !== '' && str_starts_with($path, $appPath)) {
            $appPath = '';
        }

        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $origin.$appPath.$path.$query.$fragment;
    }
}
