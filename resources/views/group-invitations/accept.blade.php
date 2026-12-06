<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Group invitation</h1>
    </x-slot>

    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-4">
            <p class="text-gray-700 dark:text-gray-300">You have been invited to join <strong>{{ $invitation->group?->name }}</strong>.</p>
            <form method="POST" action="{{ route('group-invitations.accept', ['invitation' => $invitation, 'token' => $invitation->token]) }}">
                @csrf
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Accept invitation</button>
            </form>
        </div>
    </div>
</x-app-layout>
