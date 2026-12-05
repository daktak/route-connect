@if(config('groups.enabled', true))
    <section>
        <header>
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                {{ __('Groups') }}
            </h2>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ __('Groups you belong to.') }}
            </p>
        </header>

        <ul class="mt-4 space-y-2">
            @forelse($groupMemberships as $membership)
                <li class="flex items-center justify-between gap-4 rounded-lg border border-gray-100 dark:border-gray-800 px-4 py-3">
                    <a href="{{ route('groups.show', $membership->group) }}" class="font-medium text-primary hover:underline">
                        {{ $membership->group->name }}
                    </a>
                    <span class="text-xs px-2 py-1 rounded-full bg-gray-100 dark:bg-gray-900 text-gray-700 dark:text-gray-300">
                        {{ $membership->role?->slug ?? 'member' }}
                    </span>
                </li>
            @empty
                <li class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('You are not a member of any groups.') }}
                </li>
            @endforelse
        </ul>
    </section>
@endif
