<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-4 min-w-0">
                @include('groups.partials.logo', ['group' => $group, 'size' => 'w-20 h-20'])
                <div class="min-w-0">
                    <div class="flex items-start gap-3">
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100 min-w-0">{{ $group->name }}</h1>
                        <div class="flex flex-col gap-2 shrink-0">
                            <x-share-button
                                :url="route('groups.show', $group)"
                                :title="$group->name"
                                :text="'Check out this group on Route Connect: ' . $group->name"
                            />
                            @if($isAdmin)
                                <a href="{{ route('groups.edit', $group) }}" class="px-4 py-2 border border-gray-300 rounded-lg">Edit</a>
                            @endif
                        </div>
                    </div>
                    <p class="text-gray-600 dark:text-gray-400 mt-1">{{ $group->description }}</p>
                    @if($externalUrl = $group->externalUrlFor(auth()->user()))
                        <a href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer" class="inline-block mt-2 text-sm text-primary hover:underline">
                            {{ $group->externalLinkLabel() }}
                        </a>
                    @endif
                </div>
            </div>
            <div class="flex gap-2">
                @if($isAdmin)
                    <a href="{{ route('groups.members.index', $group) }}" class="px-4 py-2 border border-gray-300 rounded-lg">Members</a>
                    <a href="{{ route('groups.join-requests.index', $group) }}" class="px-4 py-2 border border-gray-300 rounded-lg">Join requests{{ $pendingJoinRequests ? ' ('.$pendingJoinRequests.')' : '' }}</a>
                @endif
                @if($isMember)
                    <form method="POST" action="{{ route('groups.leave', $group) }}" class="inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-4 py-2 border border-red-300 text-red-600 rounded-lg">Leave group</button>
                    </form>
                @elseif(! $isAdmin)
                    @if($effectiveJoinPolicy === 'open')
                        <form method="POST" action="{{ route('groups.join', $group) }}" class="inline">
                            @csrf
                            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg">Join group</button>
                        </form>
                    @elseif($effectiveJoinPolicy === 'request')
                        <form method="POST" action="{{ route('groups.join-request', $group) }}" class="space-y-2">
                            @csrf
                            <textarea name="message" rows="2" placeholder="Optional message to group admins" class="w-full px-3 py-2 border border-gray-300 rounded-lg"></textarea>
                            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg">Request to join</button>
                        </form>
                    @else
                        <span class="text-sm text-gray-500">This group is invite only.</span>
                    @endif
                @endif
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
        <section class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-3">Permissions</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400">Route comments: {{ $group->hasPermission('allow_route_comments') ? 'Allowed' : 'Not allowed' }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">Ride comments: {{ $group->hasPermission('allow_ride_comments') ? 'Allowed' : 'Not allowed' }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">Route ratings: {{ $group->hasPermission('allow_route_ratings') ? 'Allowed' : 'Not allowed' }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">Group ride creation: {{ $group->hasPermission('allow_group_ride_creation') ? 'Allowed' : 'Not allowed' }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">Group route creation: {{ $group->hasPermission('allow_group_route_creation') ? 'Allowed' : 'Not allowed' }}</p>
            @if($isAdmin && $matrixConfigured)
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Matrix room: {{ $group->matrix_room_id ?: 'Not configured' }}</p>
            @endif
            @if($isAdmin && $matrixNotificationsAvailable)
                <p class="text-sm text-gray-600 dark:text-gray-400">Matrix notifications: {{ $group->matrixNotificationsMode() }}</p>
            @endif
            @if($isAdmin && $discordConfigured)
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Discord webhook: {{ $group->discord_webhook_url ? 'Configured' : 'Not configured' }}</p>
            @endif
            @if($isAdmin && $discordNotificationsAvailable)
                <p class="text-sm text-gray-600 dark:text-gray-400">Discord notifications: {{ $group->discordNotificationsMode() }}</p>
            @endif
            @if($isAdmin && $systemNotificationsConfigured)
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">System-wide forwarding: {{ $group->forwardsToSystemNotifications() ? 'On' : 'Off' }}</p>
            @endif
        </section>

        @if($isMember)
            <section class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-3">Members</h2>
                <ul class="space-y-2">
                    @foreach($group->members as $member)
                        <li class="text-sm text-gray-700 dark:text-gray-300">{{ $member->user?->name }} <span class="text-gray-400">{{ $member->role?->slug }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100 mb-4">Routes</h2>
            <ul class="space-y-2">
                @forelse($routes as $route)
                    <li><a href="{{ route('routes.show', $route) }}" class="text-primary">{{ $route->name }}</a></li>
                @empty
                    <li class="text-gray-500">No visible routes.</li>
                @endforelse
            </ul>
        </section>

        <section>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100 mb-4">Rides</h2>
            <ul class="space-y-2">
                @forelse($rides as $ride)
                    <li><a href="{{ route('rides.show', $ride) }}" class="text-primary">{{ $ride->title ?: 'Ride' }}</a></li>
                @empty
                    <li class="text-gray-500">No visible rides.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-app-layout>
