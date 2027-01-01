<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Edit Route</h1>
                <p class="text-gray-600 dark:text-gray-400 mt-1">{{ $route->name }}</p>
            </div>
            <a href="{{ route('routes.show', $route) }}" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 dark:text-gray-300 font-medium hover:bg-gray-50 dark:bg-gray-900 transition-colors">View Route</a>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <form method="POST" action="{{ route('routes.update', $route) }}" class="space-y-8">
            @csrf
            @method('PUT')

            <!-- Basic Info -->
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Route Details</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Route Name *</label>
                        <input type="text" name="name" value="{{ old('name', $route->name) }}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                        @error('name')
                            <p class="mt-1 text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Difficulty</label>
                        <select name="difficulty" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                            <option value="easy" {{ $route->difficulty === 'easy' ? 'selected' : '' }}>Easy</option>
                            <option value="moderate" {{ $route->difficulty === 'moderate' ? 'selected' : '' }}>Moderate</option>
                            <option value="hard" {{ $route->difficulty === 'hard' ? 'selected' : '' }}>Hard</option>
                            <option value="expert" {{ $route->difficulty === 'expert' ? 'selected' : '' }}>Expert</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <textarea name="description" rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">{{ old('description', $route->description) }}</textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Estimated Time (minutes)</label>
                        <input type="number" name="estimated_time_min" value="{{ old('estimated_time_min', $route->estimated_time_min) }}" min="1" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">External route URL (optional)</label>
                        <input type="url" name="external_url" value="{{ old('external_url', $route->external_url) }}" placeholder="https://www.komoot.com/route/..." class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                        <p class="mt-1 text-sm text-gray-500">Link to this route on Komoot, Strava, RideWithGPS, etc.</p>
                    </div>

                    <div x-data="{ visibility: '{{ old('visibility', $route->visibility === 'group' ? 'group' : 'public') }}' }">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Visibility</label>
                            <select name="visibility" x-model="visibility" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                                <option value="public">Public</option>
                                <option value="group">Group only</option>
                            </select>
                        </div>
                        <div class="mt-4" x-show="visibility === 'group'" x-cloak>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group</label>
                            <select name="group_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                                <option value="">Select group</option>
                                @if(config('groups.enabled', true) && auth()->check())
                                    @foreach(auth()->user()->groups()->get()->filter(fn ($group) => app(\App\Services\GroupPermissionService::class)->canCreateRoute(auth()->user(), $group)) as $group)
                                        <option value="{{ $group->id }}" @selected(old('group_id', $route->group_id) == $group->id)>{{ $group->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Features -->
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Route Features</h3>

                <div class="flex flex-wrap gap-2 mb-4">
                    @foreach(\App\Models\RouteFeature::FEATURE_TYPES as $type => $label)
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="features[]" value="{{ $type }}" {{ $route->features->pluck('feature_type')->contains($type) ? 'checked' : '' }} class="rounded border-gray-300 text-primary focus:ring-primary">
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                @if($route->features->where('feature_type', 'custom')->count())
                    <div class="mb-4">
                        <h4 class="font-medium text-gray-900 dark:text-gray-100 mb-2">Custom Features</h4>
                        @foreach($route->features->where('feature_type', 'custom') as $feature)
                            <div class="flex items-center gap-2 mb-2">
                                <span class="feature-badge custom">{{ $feature->icon }} {{ $feature->feature_subtype }}</span>
                                <button type="button" onclick="this.parentElement.remove()" class="text-red-600 hover:underline text-sm">Remove</button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex gap-2">
                    <input type="text" name="custom_feature" placeholder="Add custom feature..." class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                    <button type="button" onclick="addCustomFeature(this)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50 dark:bg-gray-900">Add</button>
                </div>
            </div>

            <!-- Map Preview -->
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Route Map</h3>
                <div class="aspect-video relative z-0 bg-gray-100 dark:bg-gray-800 rounded-lg overflow-hidden" x-data="routeMap({ routeGeometry: {{ Js::from($route->geometry) }}, difficulty: {{ Js::from($route->difficulty) }} })" x-init="
                    initMap();
                    if (routeGeometry) {
                        const color = getDifficultyColor(difficulty);
                        L.geoJSON(routeGeometry, { style: { color, weight: 4, opacity: 0.9 } }).addTo(routesLayer);
                        map.fitBounds(routesLayer.getBounds(), { padding: [20, 20] });
                    }
                "></div>
            </div>

            <!-- GPX File Info -->
            @if($route->gpx_file_path)
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6" x-data="gpxShare(@js(route('routes.download', $route)), @js($route->name . '.gpx'))">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">GPX File</h3>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between p-4 bg-gray-50 dark:bg-gray-900 rounded-lg">
                        <div class="flex items-center gap-3">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                            <div>
                                <p class="font-medium text-gray-900 dark:text-gray-100">{{ basename($route->gpx_file_path) }}</p>
                                <p class="text-sm text-gray-500">Uploaded {{ $route->created_at->diffForHumans() }}</p>
                            </div>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <div class="flex items-center gap-4">
                                @if($route->external_url)
                                    @php
                                        $host = strtolower((string) parse_url($route->external_url, PHP_URL_HOST));
                                        $externalLabel = match (true) {
                                            str_contains($host, 'komoot') => 'Komoot',
                                            str_contains($host, 'strava') => 'Strava',
                                            str_contains($host, 'ridewithgps') => 'RideWithGPS',
                                            str_contains($host, 'garmin') => 'Garmin',
                                            default => 'External link',
                                        };
                                    @endphp
                                    <a href="{{ $route->external_url }}" target="_blank" rel="noopener noreferrer" class="text-primary hover:underline text-sm font-medium">{{ $externalLabel }}</a>
                                @endif
                                <button type="button" x-show="ready" x-cloak @click="share()" :disabled="sharing" :aria-busy="sharing" class="text-primary hover:underline text-sm font-medium disabled:opacity-60 disabled:cursor-wait" x-text="sharing ? 'Sharing…' : 'Share'">Share</button>
                                <a href="{{ route('routes.download', $route) }}" class="text-primary hover:underline text-sm font-medium">Download</a>
                            </div>
                            <p x-show="error" x-cloak class="text-sm text-red-600" x-text="error" role="alert"></p>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Delete Route -->
            <div class="bg-red-50 border border-red-200 rounded-lg p-6">
                <h3 class="text-lg font-semibold text-red-900 mb-2">Danger Zone</h3>
                <p class="text-red-700 mb-4">Deleting this route will permanently remove it along with all ratings, comments, and associated group rides.</p>
                <button type="submit" form="delete-route-form" class="bg-red-600 text-white px-4 py-2 rounded-lg font-medium hover:bg-red-700 transition-colors">Delete Route</button>
            </div>

            <!-- Submit -->
            <div class="flex justify-end gap-4">
                <a href="{{ route('routes.show', $route) }}" class="px-6 py-3 border border-gray-300 rounded-lg text-gray-700 dark:text-gray-300 font-medium hover:bg-gray-50 dark:bg-gray-900 transition-colors">Cancel</a>
                <button type="submit" class="px-6 py-3 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover transition-colors">Save Changes</button>
            </div>
        </form>

        <form id="delete-route-form" method="POST" action="{{ route('routes.destroy', $route) }}" onsubmit="return confirm('Are you sure you want to delete this route? This cannot be undone.')" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    </div>

    <script>
        function addCustomFeature(btn) {
            const input = btn.previousElementSibling;
            const value = input.value.trim();
            if (!value) return;

            const container = btn.closest('.bg-white dark:bg-gray-800').querySelector('.flex.flex-wrap.gap-2');
            const label = document.createElement('label');
            label.className = 'inline-flex items-center gap-2 cursor-pointer';
            label.innerHTML = `<input type="checkbox" name="features[]" value="custom:${value}" checked class="rounded border-gray-300 text-primary focus:ring-primary"><span class="text-sm text-gray-700 dark:text-gray-300">${value}</span>`;
            container.appendChild(label);
            input.value = '';
        }
    </script>
</x-app-layout>