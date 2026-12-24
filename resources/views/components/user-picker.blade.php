@props([
    'name',
    'users',
    'selected' => [],
    'label' => 'Invited users',
    'multiple' => true,
    'selectedLabel' => 'Invited users',
    'placeholder' => 'Search name or email...',
])

@php
    $pickerUsers = $users->map(fn ($user) => [
        'id' => (int) $user->id,
        'name' => $user->name,
        'email' => $user->email,
    ])->values();
    $pickerSelected = collect($selected)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
@endphp

<div x-data="userPicker({{ Js::from($pickerUsers) }}, {{ Js::from($pickerSelected) }}, {{ Js::from($name) }}, {{ Js::from($multiple) }})" class="space-y-3">
    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>
    <input
        type="search"
        x-model="search"
        placeholder="{{ $placeholder }}"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent"
        autocomplete="off"
    >

    <div class="max-h-56 overflow-y-auto border border-gray-200 dark:border-gray-700 rounded-lg divide-y divide-gray-100 dark:divide-gray-800">
        <template x-for="user in filteredUsers" :key="user.id">
            <button
                type="button"
                @click="toggle(user.id)"
                class="w-full text-left p-3 hover:bg-gray-50 dark:hover:bg-gray-900 flex items-center gap-3"
            >
                <span class="w-4 h-4 rounded border border-gray-300 flex items-center justify-center flex-shrink-0" :class="isSelected(user.id) ? 'bg-primary border-primary' : ''">
                    <span x-show="isSelected(user.id)" class="text-white text-xs" x-cloak>&#10003;</span>
                </span>
                <span class="flex-1 min-w-0">
                    <span class="block font-medium text-gray-900 dark:text-gray-100 truncate" x-text="user.name"></span>
                    <span class="block text-sm text-gray-500 truncate" x-text="user.email"></span>
                </span>
            </button>
        </template>
        <template x-if="filteredUsers.length === 0">
            <p class="p-3 text-sm text-gray-500">No users match.</p>
        </template>
    </div>

    <template x-for="id in selected" :key="`invite-${id}`">
        <input type="hidden" :name="name" :value="id">
    </template>

    <section class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
        <h4 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $selectedLabel }} <span class="text-gray-400 font-normal" x-text="selected.length ? `(${selected.length})` : '(none)'"></span></h4>
        <ul class="space-y-2" x-show="selected.length > 0" x-cloak>
            <template x-for="user in selectedUsers" :key="`selected-${user.id}`">
                <li class="flex items-center justify-between gap-3 rounded-md bg-gray-50 dark:bg-gray-900 p-2">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-gray-900 dark:text-gray-100 truncate" x-text="user.name"></span>
                        <span class="block text-xs text-gray-500 truncate" x-text="user.email"></span>
                    </span>
                    <button type="button" @click="toggle(user.id)" class="text-red-600 hover:text-red-700 text-sm">Remove</button>
                </li>
            </template>
        </ul>
        <p class="text-sm text-gray-500" x-show="selected.length === 0" x-cloak>No users selected.</p>
    </section>
</div>
