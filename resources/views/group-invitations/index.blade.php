<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Pending invitations</h1>
    </x-slot>

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <ul class="space-y-3">
            @forelse($invitations as $invitation)
                <li class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-4 flex justify-between gap-4">
                    <span>{{ $invitation->group?->name }}</span>
                    <span>{{ $invitation->user?->name ?? $invitation->email }}</span>
                </li>
            @empty
                <li class="text-gray-500">No pending invitations.</li>
            @endforelse
        </ul>
    </div>
</x-app-layout>
