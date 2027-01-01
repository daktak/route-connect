@props(['route'])

@php
    $externalUrl = $route->external_url;
    $externalLabel = 'View external route';
    if ($externalUrl) {
        $host = strtolower((string) parse_url($externalUrl, PHP_URL_HOST));
        $externalLabel = match (true) {
            str_contains($host, 'komoot') => 'View on Komoot',
            str_contains($host, 'strava') => 'View on Strava',
            str_contains($host, 'ridewithgps') => 'View on RideWithGPS',
            str_contains($host, 'garmin') => 'View on Garmin',
            default => 'View external route',
        };
    }
@endphp

<div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6" x-data="gpxShare(@js(route('routes.download', $route)), @js($route->name . '.gpx'))">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">GPX File</h3>
            <p class="text-gray-500 text-sm">Download it or share it to your bike computer or phone apps</p>
        </div>
        <div class="flex flex-col items-start gap-2">
            <div class="flex flex-col sm:flex-row gap-3">
                @if($externalUrl)
                    <a href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer" class="bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-700 px-6 py-3 rounded-lg font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center justify-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                        {{ $externalLabel }}
                    </a>
                @endif
                <button type="button" x-show="ready" x-cloak @click="share()" :disabled="sharing" :aria-busy="sharing" class="bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-700 px-6 py-3 rounded-lg font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center justify-center gap-2 disabled:opacity-60 disabled:cursor-wait">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/>
                    </svg>
                    <span x-text="sharing ? 'Sharing…' : 'Share GPX'">Share GPX</span>
                </button>
                <a href="{{ route('routes.download', $route) }}" class="bg-primary text-white px-6 py-3 rounded-lg font-medium hover:bg-primary-hover transition-colors flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Download GPX
                </a>
            </div>
            <p x-show="error" x-cloak class="text-sm text-red-600" x-text="error" role="alert"></p>
        </div>
    </div>
</div>
