<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Groups</h1>
            @if($canCreate)
                <a href="{{ route('groups.create') }}" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Create group</a>
            @endif
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
        <section>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100 mb-4">My groups</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @forelse($groups->filter(fn ($group) => $memberGroupIds->contains($group->id)) as $group)
                    <a href="{{ route('groups.show', $group) }}" class="block bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-5 hover:border-primary">
                        <div class="mb-3">@include('groups.partials.logo', ['group' => $group, 'size' => 'w-12 h-12'])</div>
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $group->name }}</h3>
                        <p class="text-sm text-gray-500 mt-1">{{ $group->description }}</p>
                        <p class="text-xs text-gray-400 mt-2">{{ $group->members->count() }} members</p>
                        @if($adminGroupIds->contains($group->id))
                            <span class="inline-block mt-2 text-xs px-2 py-1 rounded bg-primary text-white">Admin</span>
                        @endif
                    </a>
                @empty
                    <p class="text-gray-500">No group memberships yet.</p>
                @endforelse
            </div>
        </section>

        <section>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100 mb-4">All groups</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @forelse($groups->filter(fn ($group) => $group->showGroupNameTo(auth()->user())) as $group)
                    @php
                        $canViewGroup = auth()->user()->can('view', $group);
                    @endphp
                    @if($canViewGroup)
                        <a href="{{ route('groups.show', $group) }}" class="block bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-5 hover:border-primary">
                            <div class="mb-3">@include('groups.partials.logo', ['group' => $group, 'size' => 'w-12 h-12'])</div>
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $group->name }}</h3>
                            <p class="text-sm text-gray-500 mt-1">{{ $group->description }}</p>
                            <p class="text-xs text-gray-400 mt-2">{{ $group->members->count() }} members</p>
                        </a>
                    @else
                        <div class="block bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-5">
                            <div class="mb-3">@include('groups.partials.logo', ['group' => $group, 'size' => 'w-12 h-12'])</div>
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $group->name }}</h3>
                            <p class="text-sm text-gray-500 mt-1">{{ $group->description }}</p>
                            <p class="text-xs text-gray-400 mt-2">{{ $group->members->count() }} members</p>
                        </div>
                    @endif
                @empty
                    <p class="text-gray-500">No groups to show.</p>
                @endforelse
            </div>
        </section>

        <a href="{{ route('group-invitations.index') }}" class="text-primary">Pending invitations</a>
        <a href="{{ route('group-invitations.my') }}" class="text-primary">My invitations</a>
    </div>
</x-app-layout>
