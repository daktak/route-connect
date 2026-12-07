<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">{{ $group->name }} members</h1>
    </x-slot>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
        <section class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Add member</h2>
            <form method="POST" action="{{ route('groups.members.store', $group) }}" class="space-y-3">
                @csrf
                <x-user-picker
                    name="user_id"
                    :users="$users->reject(fn ($user) => $user->id === auth()->id())"
                    :multiple="false"
                    label="Add member"
                    selected-label="Adding users"
                />
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg">Add</button>
            </form>
            <form method="POST" action="{{ route('groups.invitations.store', $group) }}" class="space-y-3">
                @csrf
                <x-user-picker
                    name="user_id"
                    :users="$users->reject(fn ($user) => $user->id === auth()->id())"
                    :multiple="false"
                    label="Invite member"
                />
                <button type="submit" class="px-4 py-2 border border-gray-300 rounded-lg">Invite</button>
            </form>
            <form method="POST" action="{{ route('groups.invitations.store', $group) }}" class="space-y-3">
                @csrf
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Invite by email</label>
                <input type="email" name="email" required placeholder="name@example.com" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                @error('email')
                    <p class="text-red-600 text-sm">{{ $message }}</p>
                @enderror
                <button type="submit" class="px-4 py-2 border border-gray-300 rounded-lg">Send email invite</button>
            </form>
        </section>

        <section class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Members</h2>
            <table class="w-full text-sm">
                <thead><tr><th class="text-left">User</th><th class="text-left">Role</th><th></th></tr></thead>
                <tbody>
                    @foreach($members as $member)
                        <tr class="border-t">
                            <td class="py-2">{{ $member->user?->name }}</td>
                            <td class="py-2">{{ $member->role?->slug }}</td>
                            <td class="py-2 space-x-2">
                                <form method="POST" action="{{ route('groups.members.update', [$group, $member]) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="role" value="{{ $member->isAdmin() ? 'member' : 'admin' }}">
                                    <button class="text-primary">{{ $member->isAdmin() ? 'Make member' : 'Make admin' }}</button>
                                </form>
                                <form method="POST" action="{{ route('groups.members.destroy', [$group, $member]) }}" class="inline">
                                    @csrf @method('DELETE')
                                    <button class="text-red-600">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Pending invitations</h2>
            <ul class="space-y-2">
                @forelse($pendingInvitations as $invitation)
                    <li class="flex justify-between gap-3">
                        <span>{{ $invitation->user?->name ?? $invitation->email }} <span class="text-gray-400">{{ $invitation->role?->slug }}</span></span>
                        <form method="POST" action="{{ route('groups.invitations.destroy', [$group, $invitation]) }}">
                            @csrf @method('DELETE')
                            <button class="text-red-600">Cancel</button>
                        </form>
                    </li>
                @empty
                    <li class="text-gray-500">No pending invitations.</li>
                @endforelse
            </ul>
        </section>
    </div>
    <x-email-invite-error />
</x-app-layout>
