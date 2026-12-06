@props([
    'group',
    'size' => 'w-12 h-12',
    'user' => null,
])

@php
    $viewer = $user ?? auth()->user();
    $showName = $group->showGroupNameTo($viewer);
    $logoUrl = $group->logoUrlFor($viewer);
@endphp

@if($logoUrl && $showName)
    <img src="{{ $logoUrl }}" alt="{{ $group->name }}" class="{{ $size }} rounded-full object-cover border border-gray-200 dark:border-gray-700">
@elseif($showName)
    <div class="{{ $size }} rounded-full bg-primary text-white flex items-center justify-center font-semibold">
        {{ $group->logoInitial() }}
    </div>
@else
    <div class="{{ $size }} rounded-full bg-gray-200 dark:bg-gray-700 text-gray-500 flex items-center justify-center">
        <svg class="w-1/2 h-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
    </div>
@endif
