<!DOCTYPE html>
@php
    $theme = auth()->user()?->theme ?? 'system';
    $darkClass = $theme === 'dark' ? 'dark' : '';
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $darkClass }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="app-base-url" content="{{ url('/') }}">
        <meta name="user-authenticated" content="{{ auth()->check() ? '1' : '0' }}">
        <meta name="route-view-mode" content="{{ auth()->user()?->route_view_mode }}">
        <meta name="user-theme" content="{{ auth()->user()?->theme }}">
        <meta name="theme-color" content="#2563eb" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#111827" media="(prefers-color-scheme: dark)">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'Route Connect') }}">

        <link rel="manifest" href="{{ url('manifest.webmanifest') }}">
        <link rel="icon" href="{{ url('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" href="{{ url('icons/favicon-32x32.png') }}" sizes="32x32">
        <link rel="icon" type="image/png" href="{{ url('icons/favicon-16x16.png') }}" sizes="16x16">
        <link rel="apple-touch-icon" href="{{ url('icons/apple-touch-icon.png') }}">

        <title>{{ config('app.name', 'Route Connect') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <script>
            (function () {
                var theme = @json($theme);
                var isAuth = @json(auth()->check());
                if (!isAuth) {
                    try { theme = localStorage.getItem('theme') || 'system'; } catch (e) { theme = 'system'; }
                }
                var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) document.documentElement.classList.add('dark');
                else document.documentElement.classList.remove('dark');
            })();
        </script>
    </head>
    <body class="font-sans antialiased bg-gray-50 dark:bg-gray-900 dark:bg-gray-900 text-gray-900 dark:text-gray-100 dark:text-gray-100">
        <div class="min-h-screen bg-gray-50 dark:bg-gray-900 dark:bg-gray-900 flex flex-col">
            @include('layouts.navigation')

            @if (session('success'))
                <div id="flash-success" class="bg-green-50 border-b border-green-200">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between gap-4">
                        <p class="text-green-800 text-sm font-medium flex items-center gap-2">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                            {{ session('success') }}
                        </p>
                        <button type="button" onclick="this.closest('#flash-success').remove()" class="text-green-700 hover:text-green-900 text-sm font-medium flex-shrink-0">Dismiss</button>
                    </div>
                </div>
            @endif

            @if (session('error'))
                <div id="flash-error" class="bg-red-50 border-b border-red-200">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between gap-4">
                        <p class="text-red-800 text-sm font-medium flex items-center gap-2">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                            {{ session('error') }}
                        </p>
                        <button type="button" onclick="this.closest('#flash-error').remove()" class="text-red-700 hover:text-red-900 text-sm font-medium flex-shrink-0">Dismiss</button>
                    </div>
                </div>
            @endif

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white dark:bg-gray-800 shadow-sm sticky top-16 z-[1000]">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main class="flex-1">
                {{ $slot }}
            </main>

            <!-- Footer -->
            <footer class="bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 py-8">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-gray-500 text-sm">
                    <p>&copy; {{ date('Y') }} {{ config('app.name') }}. <a href="https://github.com/daktak/route-connect" target="_blank" rel="noopener noreferrer" class="underline hover:text-gray-700 dark:text-gray-300">View on GitHub</a></p>
                    <p class="mt-1">Version: {{ trim(exec('git rev-parse --short HEAD 2>/dev/null') ?: 'unknown') }}</p>
                </div>
            </footer>
        </div>
    </body>
</html>