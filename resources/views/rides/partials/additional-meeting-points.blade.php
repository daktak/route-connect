@php
    $additionalMeetingPoints = old('meeting_points', $ride?->meetingPoints?->map(fn ($point) => [
        'id' => $point->id,
        'name' => $point->name,
        'lat' => (float) $point->lat,
        'lng' => (float) $point->lng,
        'meeting_time' => substr($point->meeting_time, 0, 5),
    ])->values()->all() ?? []) ?? [];

    $startInput = old('ride_date', $ride?->ride_date?->format('Y-m-d\TH:i'));
    $startTime = $startInput ? substr((string) $startInput, 11, 5) : '';
@endphp

<div x-data="rideMeetingPoints({
        points: {{ Js::from($additionalMeetingPoints) }},
        route: {{ Js::from($defaultRoute ?? null) }},
        geometryUrlTemplate: {{ Js::from(route('routes.geometry', ['route' => '__ID__'])) }},
        start: {{ Js::from($ride?->meeting_point_lat && $ride?->meeting_point_lng
            ? ['lat' => (float) $ride->meeting_point_lat, 'lng' => (float) $ride->meeting_point_lng, 'name' => $ride->meeting_point_name] : null)
        }}
    })" class="border-t border-gray-100 dark:border-gray-800 pt-3 space-y-2">

    <div class="flex items-center justify-between gap-3">
        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Additional meeting points</label>
        <button type="button" @click="addPoint()" :disabled="!route || !routeCoordinates.length" class="px-2 py-1 border border-gray-300 rounded-lg text-sm hover:bg-gray-50 dark:bg-gray-900 dark:border-gray-700 disabled:opacity-50 disabled:cursor-not-allowed" aria-label="Add meeting point">&plus;</button>
    </div>

    <template x-for="(point, index) in points" :key="point.key">
        <div class="grid grid-cols-[1fr_5.5rem_auto] gap-2 items-center rounded-lg border border-gray-100 dark:border-gray-800 p-2"
             :class="{'ring-1 ring-primary': activeIndex === index}"
             @click="selectPoint(index)">
            <input type="text" :name="`meeting_points[${index}][name]`" x-model="point.name" placeholder="Name (optional)" maxlength="255" aria-label="Meeting point name" class="w-full px-2 py-1 border border-transparent rounded text-sm focus:border-transparent focus:ring-0 dark:text-gray-200">
            <input type="time" :name="`meeting_points[${index}][meeting_time]`" x-model="point.meeting_time" :min="startTime" required aria-label="Meeting point time" class="w-full px-2 py-1 border border-gray-300 rounded text-sm focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-800 dark:border-gray-600 dark:text-gray-200">
            <button type="button" @click.stop="removePoint(index)" title="Remove meeting point" aria-label="Remove meeting point" class="text-red-500 hover:text-red-700 dark:text-red-400 hover:dark:text-red-300">&minus;</button>
            <input type="hidden" :name="`meeting_points[${index}][id]`" :value="point.id ?? ''">
            <input type="hidden" :name="`meeting_points[${index}][lat]`" :value="point.lat">
            <input type="hidden" :name="`meeting_points[${index}][lng]`" :value="point.lng">
        </div>
    </template>

    <template x-if="pickerOpen && routeCoordinates.length">
        <div class="space-y-2">
            <div class="h-56 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-800" x-ref="map"></div>
            <input type="range" min="0" :max="routeLengthKm" step="0.1" x-model.number="sliderKm" @input="onSlider()" :disabled="activeIndex === null" aria-label="Position along route" class="w-full h-2 bg-gray-200 dark:bg-gray-700 rounded-lg appearance-none cursor-pointer accent-primary disabled:opacity-50">
            <p class="text-xs text-gray-500 dark:text-gray-400" x-text="`${sliderKm.toFixed(1)} km / ${routeLengthKm.toFixed(1)} km`"></p>
        </div>
    </template>

    @foreach($errors->getBag('default')->keys() as $key)
        @if($key === 'meeting_points' || str_starts_with($key, 'meeting_points.'))
            <p class="mt-1 text-red-600 text-xs">{{ $errors->first($key) }}</p>
        @endif
    @endforeach
</div>
