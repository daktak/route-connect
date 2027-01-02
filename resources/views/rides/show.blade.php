<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-start gap-3">
                    <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100 min-w-0">{{ $ride->title ?? $ride->route->name }}</h1>
                    <div class="flex flex-col gap-2 shrink-0">
                        @unless($ride->isInviteOnly())
                            <x-share-button
                                :url="route('rides.show', $ride)"
                                :title="$ride->title ?? $ride->route->name"
                                :text="'Join this ride on Route Connect: ' . ($ride->title ?? $ride->route->name) . ' — ' . $ride->ride_date->timezone($ride->timezoneName())->format('D, M j, Y g:i A')"
                            />
                        @endunless
                        @can('update', $ride)
                            <a href="{{ route('rides.edit', $ride) }}" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 dark:text-gray-300 font-medium hover:bg-gray-50 dark:bg-gray-900 transition-colors">Edit</a>
                        @endcan
                    </div>
                </div>
                <p class="text-gray-600 dark:text-gray-400 mt-1">
                    {{ $ride->ride_date->timezone($ride->timezoneName())->format('l, F j, Y \a\t g:i A') }}
                    @if($ride->meeting_point_name)
                        • {{ $ride->meeting_point_name }}
                    @endif
                </p>
                @if($ride->group)
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                        Group:
                        @if(config('groups.enabled', true))
                            <a href="{{ route('groups.show', $ride->group) }}" class="text-primary hover:underline">{{ $ride->group->name }}</a>
                        @else
                            {{ $ride->group->name }}
                        @endif
                    </p>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <span class="ride-status {{ $ride->status }}">{{ ucfirst($ride->status) }}</span>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Main Content -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Route Map -->
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="aspect-video relative">
                        <div id="ride-map" class="absolute inset-0 z-0" x-data="routeMap({
                            routeGeometry: {{ Js::from($ride->route->geometry) }},
                            difficulty: {{ Js::from($ride->route->difficulty) }},
                            meetingPoint: {{ Js::from(
                                $ride->meeting_point_lat && $ride->meeting_point_lng
                                    ? ['lat' => (float) $ride->meeting_point_lat, 'lng' => (float) $ride->meeting_point_lng, 'name' => $ride->meeting_point_name]
                                    : null
                            ) }}
                        })" x-init="initMap()"></div>
                    </div>
                </div>

                <!-- Ride Details -->
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Ride Details</h3>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @if($ride->group)
                            <div>
                                <dt class="text-sm text-gray-500">Group</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100">
                                    @if(config('groups.enabled', true))
                                        <a href="{{ route('groups.show', $ride->group) }}" class="text-primary hover:underline">{{ $ride->group->name }}</a>
                                    @else
                                        {{ $ride->group->name }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-sm text-gray-500">Date & Time</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $ride->ride_date->timezone($ride->timezoneName())->format('l, F j, Y \a\t g:i A') }} <span class="text-gray-400" title="Ride timezone">{{ $ride->timezoneName() }}</span></dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">Meeting Point</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $ride->meeting_point_name ?? 'Not specified' }}
                                @php
                                    $meetingPointMapUrl = $ride->meetingPointMapUrl();
                                @endphp
                                @if($meetingPointMapUrl)
                                    <div x-data="rideDistance({{ $ride->meeting_point_lat }}, {{ $ride->meeting_point_lng }}, {{ Js::from($ride->meeting_point_name) }})" class="mt-1 text-sm text-gray-500" x-text="displayText"></div>
                                    <a href="{{ $meetingPointMapUrl }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-flex items-center gap-1 text-sm text-primary hover:underline">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        Open in Google Maps
                                    </a>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">Additional meeting points</dt>
                            <dd class="text-sm text-gray-900 dark:text-gray-100">
                                @if($ride->meetingPoints->isNotEmpty())
                                    <ul class="list-disc pl-5 space-y-1 text-sm dark:text-gray-300">
                                        @foreach($ride->meetingPoints as $point)
                                            <li>
                                                <span class="font-medium">{{ $point->name ?: 'Meeting point ' . ($loop->index + 1) }}</span>
                                                <span class="ml-2 text-gray-500 dark:text-gray-400">{{ $point->timeOn($ride->ride_date, $ride->timezoneName())->format('g:i A') }}</span>
                                                @if($point->mapUrl())
                                                    <a href="{{ $point->mapUrl() }}" target="_blank" rel="noopener noreferrer" class="text-primary hover:underline text-sm ml-2">Open in Google Maps</a>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="text-gray-500 dark:text-gray-400 italic">None added.</p>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">{{ $multipleRoutes ? 'Routes' : 'Route' }}</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">
                                <ul class="space-y-1">
                                    @foreach($ride->routeOptions as $option)
                                        <li class="flex items-center gap-2">
                                            <a href="{{ route('routes.show', $option->route) }}" class="text-primary hover:underline">{{ $option->route->name }}</a>
                                            @if($multipleRoutes && $loop->first)
                                                <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 font-medium">Default</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">Distance / Elevation</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $ride->route->distance_km }} km • {{ $ride->route->elevation_gain_m }}m</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">Difficulty</dt>
                            <dd><span class="difficulty-badge {{ $ride->route->difficulty }}">{{ ucfirst($ride->route->difficulty) }}</span></dd>
                        </div>
                        <div>
                            <dt class="text-sm text-gray-500">Max Participants</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $ride->max_participants ?? 'No limit' }}</dd>
                        </div>
<div>
                            <dt class="text-sm text-gray-500">Organizer</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $ride->organizer->name }}</dd>
                        </div>
                        @if($ride->weather && ($ride->weather['sunrise'] ?? null) && ($ride->weather['sunset'] ?? null))
                            @php
                                $tz = $ride->timezoneName();
                                $sunrise = \Carbon\Carbon::parse($ride->weather['sunrise'])->timezone($tz);
                                $sunset = \Carbon\Carbon::parse($ride->weather['sunset'])->timezone($tz);
                                $rideTime = $ride->ride_date;
                                $duration = $ride->route->estimated_time_min ?? 0;
                                $rideEnd = $rideTime->copy()->addMinutes($duration);

                                $beforeSunrise = $rideTime->lt($sunrise);
                                $afterSunset = $rideEnd->gt($sunset);
                                $showLightWarning = $beforeSunrise || $afterSunset;

                                $showSunrise = $beforeSunrise;
                                $relevantTime = $showSunrise ? $sunrise : $sunset;
                                $timeLabel = $showSunrise ? 'Sunrise' : 'Sunset';
                            @endphp
                            <div class="md:col-span-2 flex items-center gap-2 text-sm {{ $showLightWarning ? 'text-amber-600 bg-amber-50 px-3 py-2 rounded' : 'text-gray-500' }}">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                                </svg>
                                <span>{{ $timeLabel }} {{ $relevantTime->format('g:i A') }}
                                    @if($showLightWarning)
                                        <span class="font-medium ml-2">⚠ Bring a light</span>
                                    @endif
                                </span>
                            </div>
                        @endif
                        <div class="md:col-span-2">
                            <dt class="text-sm text-gray-500">Description</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100 whitespace-pre-line">{{ $ride->description ?? 'No description provided' }}</dd>
                        </div>
                    </dl>
                </div>

                @php
                    $singleRideRoute = $ride->routeOptions->count() === 1 ? $ride->routeOptions->first()?->route : null;
                @endphp
                @if($singleRideRoute)
                    <x-route-gpx-card :route="$singleRideRoute" />
                @endif

                @if($ride->hasVoting())
                    @php
                        $voteCounts = $ride->voteCounts();
                        $totalVotes = array_sum($voteCounts);
                        $leadingRouteId = $ride->leadingRouteId();
                        $myAttendee = $ride->attendees->firstWhere('user_id', auth()->id());
                        $canVote = auth()->check() && $myAttendee?->status === 'confirmed';
                        $myVote = auth()->check() ? $ride->currentUserVote(auth()->id()) : null;
                        $selectedRouteId = $myVote?->route_id;
                    @endphp
                    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800" x-data="rideVote({{ $ride->id }}, {{ Js::from($selectedRouteId ? (int) $selectedRouteId : null) }})">
                        <div class="p-6 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Route Voting</h3>
                                <p class="text-sm text-gray-500 mt-1">{{ $totalVotes }} {{ \Illuminate\Support\Str::plural('vote', $totalVotes) }} cast</p>
                            </div>
                            @if($canVote)
                                <span class="text-sm text-primary font-medium" x-show="vote" x-cloak>Your vote is saved</span>
                            @elseif(auth()->check())
                                <span class="text-sm text-gray-500">Only confirmed riders can vote</span>
                            @else
                                <a href="{{ route('login') }}" class="text-sm text-primary hover:underline">Log in to vote</a>
                            @endif
                        </div>

                        <div class="divide-y divide-gray-100">
                            @foreach($ride->routeOptions as $option)
                                @php
                                    $count = $voteCounts[$option->route_id] ?? 0;
                                    $pct = $totalVotes > 0 ? round(($count / $totalVotes) * 100) : 0;
                                    $isLeading = $leadingRouteId === $option->route_id && $totalVotes > 0;
                                    $route = $option->route;
                                @endphp
                                <div class="p-4">
                                    <div class="flex items-start justify-between gap-4">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <a href="{{ route('routes.show', $route) }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-primary truncate">{{ $route->name }}</a>
                                                @if($isLeading)
                                                    <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-medium">Leading</span>
                                                @endif
                                                <span class="difficulty-badge {{ $route->difficulty }}">{{ ucfirst($route->difficulty) }}</span>
                                            </div>
                                            <p class="text-sm text-gray-500 mt-1">{{ $route->distance_km }} km • {{ $route->elevation_gain_m }}m</p>
                                        </div>
                                        <div class="flex items-center gap-3 flex-shrink-0">
                                            <div class="text-right">
                                                <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $count }}</p>
                                                <p class="text-xs text-gray-500">{{ $pct }}%</p>
                                            </div>
                                            @if($canVote)
                                                <button type="button" @click="cast({{ $option->route_id }})" :disabled="loading"
                                                    :class="vote === {{ $option->route_id }} ? 'bg-primary text-white' : 'border border-primary text-primary hover:bg-primary hover:text-white'"
                                                    class="px-3 py-1.5 rounded-lg text-sm font-medium transition-colors disabled:opacity-50">
                                                    <span x-show="vote === {{ $option->route_id }}" x-cloak>Voted</span>
                                                    <span x-show="vote !== {{ $option->route_id }}" x-cloak>Vote</span>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="mt-3 h-2 bg-gray-100 dark:bg-gray-800 rounded-full overflow-hidden">
                                        <div class="h-full bg-primary rounded-full transition-all" style="width: {{ $pct }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Attendees -->
                @php
                    $meetingPoints = $ride->allMeetingPoints();
                    $currentAttendees = $ride->attendees()->where('ride_version', $ride->version)->with('user', 'startMeetingPoint')->get();
                    $confirmedAttendees = $currentAttendees->where('status', 'confirmed')->values();
                    $otherResponses = $currentAttendees->filter(fn ($a) => $a->status !== 'confirmed')->values();
                    $myAttendee = $currentAttendees->firstWhere('user_id', auth()->id());
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800">
                    <div class="p-6 border-b border-gray-100 dark:border-gray-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Attendees ({{ $ride->attendees_count }}{{ $ride->max_participants ? ' / ' . $ride->max_participants : '' }})</h3>
                        @auth
                            <div class="flex flex-col items-stretch sm:items-end gap-2">
                                @if($isAttendee && ! $ride->isLocked())
                                    @php
                                        $calendarTitle = $ride->title ?? $ride->leadingRoute()?->name ?? $ride->route?->name ?? 'Ride';
                                        $calendarFilename = (\Illuminate\Support\Str::slug($calendarTitle) ?: 'ride').'-'.$ride->id.'.ics';
                                        $startPoint = $myAttendee?->startMeetingPoint;
                                        $calendarTimezone = $ride->timezoneName();
                                        $calendarStart = ($startPoint && $startPoint->meeting_time)
                                            ? $startPoint->timeOn($ride->ride_date, $calendarTimezone)->utc()
                                            : $ride->ride_date->copy()->utc();
                                        $calendarMinutes = max(30, (int) ($ride->leadingRoute()?->estimated_time_min ?? $ride->route?->estimated_time_min ?? 120));
                                        $calendarEnd = $calendarStart->copy()->addMinutes($calendarMinutes);
                                        $calendarLocation = $startPoint?->name ?: ($ride->meeting_point_name ?: '');
                                        $calendarDetails = route('rides.show', $ride);
                                        if ($ride->description) {
                                            $calendarDetails .= "\n\n".$ride->description;
                                        }
                                        $googleCalendarUrl = 'https://calendar.google.com/calendar/render?action=TEMPLATE'
                                            .'&text='.urlencode($calendarTitle)
                                            .'&dates='.$calendarStart->format('Ymd\THis\Z').'/'.$calendarEnd->format('Ymd\THis\Z')
                                            .'&details='.urlencode($calendarDetails)
                                            .'&location='.urlencode($calendarLocation)
                                            .'&ctz='.urlencode($calendarTimezone);
                                    @endphp
                                    <div class="flex flex-wrap gap-2">
                                        <a
                                            href="{{ route('rides.calendar', $ride) }}"
                                            x-data="calendarShare(@js(route('rides.calendar', $ride)), @js($calendarFilename), @js($calendarTitle))"
                                            @click.prevent="shareOrDownload()"
                                            :class="sharing ? 'opacity-75 pointer-events-none' : ''"
                                            class="inline-flex items-center justify-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                                        >
                                            <span x-text="sharing ? 'Preparing…' : 'Add to calendar (.ics)'">Add to calendar (.ics)</span>
                                        </a>
                                        <a
                                            href="{{ $googleCalendarUrl }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center justify-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                                        >
                                            Google Calendar
                                        </a>
                                    </div>
                                @endif
                                @if(! $ride->isLocked())
                                    <div x-data="rideJoin({{ $ride->id }}, {{ auth()->id() }}, {{ Js::from($myAttendee->status ?? null) }}, {{ $ride->version }}, {{ Js::from([
                                        'startMeetingPointId' => $myAttendee?->start_meeting_point_id,
                                        'meetingPoints' => $meetingPoints->map(fn ($mp) => ['id' => $mp['id'], 'label' => $mp['label'], 'time_label' => $mp['time_label']])->values(),
                                        'multipleMeetingPoints' => $ride->hasMultipleMeetingPoints(),
                                    ]) }})" class="space-y-2">
                                        <div x-show="multipleMeetingPoints" x-cloak class="w-full">
                                            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Starting meeting point</label>
                                            <select x-model="startMeetingPointId" @change="updateStartMeetingPoint()" class="w-full px-2 py-1 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-800 dark:border-gray-600 dark:text-gray-200">
                                                <option value="">{{ $meetingPoints[0]['label'] ?? 'Ride start' }}</option>
                                                @foreach($ride->meetingPoints as $point)
                                                    <option value="{{ $point->id }}">{{ $point->name ?: 'Meeting point ' . $loop->iteration }}{{ $point->meeting_time ? ' • ' . \Carbon\Carbon::parse($point->meeting_time)->format('g:i A') : '' }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button @click="toggle()" :disabled="loading" :class="buttonClass + ' px-4 py-2 rounded-lg text-sm font-medium text-white transition-colors'" x-text="buttonText"></button>
                                    </div>
                                @else
                                    <p class="text-sm text-gray-500 dark:text-gray-400">This ride is {{ $ride->status }}.</p>
                                @endif
                            </div>
                        @else
                            @unless($ride->isLocked())
                                <a href="{{ route('login') }}" class="px-4 py-2 bg-primary text-white rounded-lg text-sm font-medium hover:bg-primary-hover transition-colors">Log in to join</a>
                            @endunless
                        @endauth
                    </div>

                    <div class="divide-y divide-gray-100">
                        @foreach($meetingPoints as $meetingPoint)
                            @php
                                $groupAttendees = $confirmedAttendees->filter(fn ($a) => $a->startMeetingPointKey() === $meetingPoint['key'])->values();
                            @endphp
                            <div class="bg-gray-50 dark:bg-gray-900/50 px-4 py-2 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">{{ $meetingPoint['label'] }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $meetingPoint['time_label'] }}{{ $meetingPoint['is_primary'] ? ' • Ride start' : '' }}</p>
                                </div>
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $groupAttendees->count() }} {{ \Illuminate\Support\Str::plural('rider', $groupAttendees->count()) }}</span>
                            </div>
                            @forelse($groupAttendees as $attendee)
                                <div class="p-4 flex items-center justify-between hover:bg-gray-50 dark:bg-gray-900">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-white font-medium">
                                            {{ strtoupper($attendee->user->name[0]) }}
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-900 dark:text-gray-100">{{ $attendee->user->name }}</p>
                                            <p class="text-sm text-gray-500">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">I'm in</span>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300">Starting at {{ $meetingPoint['label'] }}</span>
                                                @if($attendee->joined_at)
                                                    • Joined {{ $attendee->joined_at->diffForHumans() }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    @if($attendee->note)
                                        <p class="text-sm text-gray-500 max-w-xs">{{ $attendee->note }}</p>
                                    @endif
                                </div>
                            @empty
                                <div class="p-4 text-sm text-gray-500 dark:text-gray-400">No riders starting here.</div>
                            @endforelse
                        @endforeach

                        @if($otherResponses->isNotEmpty())
                            <div class="px-4 py-2 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-100 dark:border-gray-800">
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Other responses</p>
                            </div>
                            @foreach($otherResponses as $attendee)
                                <div class="p-4 flex items-center justify-between hover:bg-gray-50 dark:bg-gray-900">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-white font-medium">
                                            {{ strtoupper($attendee->user->name[0]) }}
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-900 dark:text-gray-100">{{ $attendee->user->name }}</p>
                                            <p class="text-sm text-gray-500">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $attendee->status === 'tentative' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800' }}">
                                                    {{ ucfirst($attendee->status) }}
                                                </span>
                                                @if($attendee->joined_at)
                                                    • Joined {{ $attendee->joined_at->diffForHumans() }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    @if($attendee->note)
                                        <p class="text-sm text-gray-500 max-w-xs">{{ $attendee->note }}</p>
                                    @endif
                                </div>
                            @endforeach
                        @endif

                        @if($currentAttendees->isEmpty())
                            <div class="p-6 text-center text-gray-500">No attendees yet. Be the first to join!</div>
                        @endif
                    </div>
                </div>

                <!-- Comments -->
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Comments ({{ $ride->comments()->count() }})</h3>

                    @if($isAttendee)
                        <form @submit.prevent="submit()" x-data="routeComments('{{ route('rides.comments.store', $ride) }}')" class="mb-6">
                            <textarea name="content" x-model="content" rows="3" placeholder="Write a comment..." class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent" required></textarea>
                            <div class="mt-2 flex justify-end">
                                <button type="submit" :disabled="posting" class="bg-primary text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-primary-hover transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span x-show="!posting">Post Comment</span>
                                    <span x-show="posting" x-cloak>Posting...</span>
                                </button>
                            </div>
                        </form>
                    @elseif(auth()->check())
                        <p class="text-center text-gray-500 py-4">Only attendees can comment on this ride.</p>
                    @else
                        <p class="text-center text-gray-500 py-4"><a href="{{ route('login') }}" class="text-primary hover:underline">Log in</a> to comment.</p>
                    @endif

                    <div id="comments-list" class="space-y-6">
                        @foreach($ride->comments as $comment)
                            @include('rides.partials.comment', ['comment' => $comment])
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="lg:col-span-1 space-y-6">
                <!-- Route Info Card -->
                @php
                    $leadingRoute = $ride->leadingRoute();
                    $hasMultipleRoutes = $ride->routeOptions->count() > 1;
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">{{ $hasMultipleRoutes ? 'Leading Route' : 'Route Info' }}</h3>
                    <p class="font-medium text-gray-900 dark:text-gray-100 mb-3">
                        <a href="{{ route('routes.show', $leadingRoute) }}" class="text-primary hover:underline">{{ $leadingRoute->name }}</a>
                    </p>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Distance</span>
                            <span class="font-semibold">{{ $leadingRoute->distance_km }} km</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Elevation Gain</span>
                            <span class="font-semibold">{{ $leadingRoute->elevation_gain_m }} m</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Difficulty</span>
                            <span class="difficulty-badge {{ $leadingRoute->difficulty }}">{{ ucfirst($leadingRoute->difficulty) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Est. Time</span>
                            <span class="font-semibold">{{ $leadingRoute->formatted_duration ?? '—' }}</span>
                        </div>
                    </div>
                    <a href="{{ route('routes.show', $leadingRoute) }}" class="mt-4 bg-primary text-white px-6 py-3 rounded-lg font-medium hover:bg-primary-hover transition-colors flex items-center justify-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                        </svg>
                        View Route
                    </a>
                </div>

                @if($ride->weather)
                    @include('rides.partials.weather', [
                        'weather' => $ride->weather,
                        'airQuality' => $ride->airQuality,
                        'location' => $ride->meeting_point_name ?: $ride->route->name . ' start',
                        'variant' => 'detail',
                        'tz' => $ride->timezoneName(),
                    ])
                @endif

                <!-- Organizer -->
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Organizer</h3>
                    <div class="flex items-center gap-4">
                        <div class="w-14 h-14 rounded-full bg-primary flex items-center justify-center text-white font-bold text-xl">
                            {{ strtoupper($ride->organizer->name[0]) }}
                        </div>
                        <div>
                            <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $ride->organizer->name }}</p>
                            <p class="text-sm text-gray-500">{{ $ride->organizer->routes()->count() }} routes</p>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                @auth
                    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-3">
                        @can('update', $ride)
                            <a href="{{ route('rides.edit', $ride) }}" class="w-full bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 px-4 py-3 rounded-lg text-center font-medium hover:bg-gray-200 transition-colors block">Edit Ride</a>
                        @endcan
                        @can('delete', $ride)
                            <form method="POST" action="{{ route('rides.destroy', $ride) }}" onsubmit="return confirm('Delete this ride?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="w-full bg-red-600 text-white px-4 py-3 rounded-lg font-medium hover:bg-red-700 transition-colors">Cancel Ride</button>
                            </form>
                        @endcan
                    </div>
                @endauth
            </aside>
        </div>
    </div>
</x-app-layout>
