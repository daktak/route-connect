<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">{{ $group->name }} join requests</h1>
            <a href="{{ route('groups.show', $group) }}" class="px-4 py-2 border border-gray-300 rounded-lg">Back to group</a>
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            <ul class="space-y-4">
                @forelse($joinRequests as $joinRequest)
                    <li class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-gray-100 dark:border-gray-800 pb-4">
                        <div>
                            <p class="font-medium text-gray-900 dark:text-gray-100">{{ $joinRequest->user?->name }}</p>
                            <p class="text-sm text-gray-500">{{ $joinRequest->user?->email }}</p>
                            @if($joinRequest->message)
                                <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">{{ $joinRequest->message }}</p>
                            @endif
                            <p class="text-xs text-gray-400 mt-1">{{ $joinRequest->created_at->diffForHumans() }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <form method="POST" action="{{ route('groups.join-requests.approve', [$group, $joinRequest]) }}">
                                @csrf
                                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg">Approve</button>
                            </form>
                            <form method="POST" action="{{ route('groups.join-requests.decline', [$group, $joinRequest]) }}">
                                @csrf
                                <button type="submit" class="px-4 py-2 border border-red-300 text-red-600 rounded-lg">Decline</button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="text-gray-500">No pending join requests.</li>
                @endforelse
            </ul>
        </div>
    </div>
</x-app-layout>
