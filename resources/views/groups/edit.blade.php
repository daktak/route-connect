<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Edit {{ $group->name }}</h1>
    </x-slot>

    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <form method="POST" action="{{ route('groups.update', $group) }}" x-data="{
            matrixMode: @js(old('matrix_notifications_mode', $group->matrixNotificationsMode())),
            discordMode: @js(old('discord_notifications_mode', $group->discordNotificationsMode())),
            matrixRoom: @js(old('matrix_room_id', $group->matrix_room_id ?? '')),
            discordWebhook: @js(old('discord_webhook_url', $group->discord_webhook_url ?? '')),
            showName: {{ $group->show_group_name_to_nonmembers ? 'true' : 'false' }}
        }" class="space-y-4 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name *</label>
                <input type="text" name="name" value="{{ old('name', $group->name) }}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug *</label>
                <input type="text" name="slug" value="{{ old('slug', $group->slug) }}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-lg">{{ old('description', $group->description) }}</textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group link</label>
                <input type="url" name="external_url" value="{{ old('external_url', $group->external_url) }}" placeholder="https://chat.whatsapp.com/..." class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                <p class="mt-1 text-xs text-gray-500">WhatsApp, Discord, Matrix, Facebook, or another community link.</p>
                @error('external_url')
                    <p class="mt-1 text-red-600 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">Permissions</legend>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_comments" value="1" @checked(old('allow_route_comments', $group->hasPermission('allow_route_comments')))> Route comments</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_ride_comments" value="1" @checked(old('allow_ride_comments', $group->hasPermission('allow_ride_comments')))> Ride comments</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_ratings" value="1" @checked(old('allow_route_ratings', $group->hasPermission('allow_route_ratings')))> Route ratings</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_ride_creation" value="1" @checked(old('allow_group_ride_creation', $group->hasPermission('allow_group_ride_creation')))> Group ride creation</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_route_creation" value="1" @checked(old('allow_group_route_creation', $group->hasPermission('allow_group_route_creation')))> Group route creation</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="show_group_name_to_nonmembers" value="1" x-model="showName" @checked(old('show_group_name_to_nonmembers', $group->show_group_name_to_nonmembers))> Show group name to non-members in All groups</label>
            </fieldset>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Who can join?</label>
                <select name="join_policy" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    <option value="open" @selected(old('join_policy', $group->join_policy) === 'open')>Open - anyone can join</option>
                    <option value="request" @selected(old('join_policy', $group->join_policy) === 'request')>Request - group admin approves</option>
                    <option value="invite" @selected(old('join_policy', $group->join_policy ?: 'invite') === 'invite')>Invite only</option>
                </select>
                <p class="mt-1 text-xs text-amber-600" x-show="!showName" x-cloak>Hidden group names are invite only.</p>
            </div>
            @if($matrixConfigured)
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix room ID</label>
                    <input type="text" name="matrix_room_id" x-model="matrixRoom" value="{{ old('matrix_room_id', $group->matrix_room_id) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div x-show="matrixRoom.trim() !== ''" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix notifications</label>
                    <select name="matrix_notifications_mode" x-model="matrixMode" :disabled="matrixRoom.trim() === ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="group" @selected(old('matrix_notifications_mode', $group->matrix_notifications_mode) === 'group')>Group only</option>
                        <option value="group_and_open" @selected(old('matrix_notifications_mode', $group->matrix_notifications_mode) === 'group_and_open')>Group + open</option>
                    </select>
                </div>
            @endif
            @if($discordConfigured)
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Discord webhook URL</label>
                    <input type="url" name="discord_webhook_url" x-model="discordWebhook" value="{{ old('discord_webhook_url', $group->discord_webhook_url) }}" placeholder="https://discord.com/api/webhooks/..." class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @error('discord_webhook_url')
                        <p class="mt-1 text-red-600 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-show="discordWebhook.trim() !== ''" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Discord notifications</label>
                    <select name="discord_notifications_mode" x-model="discordMode" :disabled="discordWebhook.trim() === ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="group" @selected(old('discord_notifications_mode', $group->discord_notifications_mode) === 'group')>Group only</option>
                        <option value="group_and_open" @selected(old('discord_notifications_mode', $group->discord_notifications_mode) === 'group_and_open')>Group + open</option>
                    </select>
                </div>
            @endif
            @if($matrixConfigured || $discordConfigured)
                <fieldset class="space-y-2 border-t border-gray-100 dark:border-gray-800 pt-4" x-show="matrixRoom.trim() !== '' || discordWebhook.trim() !== ''" x-cloak>
                    <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">Group notifications</legend>
                    <input type="hidden" name="notification_settings_submitted" value="1">
                    @foreach($notificationEvents as $event => $label)
                        <label
                            class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"
                            @if($event === \App\Support\GroupNotificationEvents::OPEN_RIDES) x-show="(matrixRoom.trim() !== '' && matrixMode === 'group_and_open') || (discordWebhook.trim() !== '' && discordMode === 'group_and_open')" x-cloak @endif
                        >
                            <input type="checkbox" name="notification_settings[{{ $event }}]" value="1" @checked(old("notification_settings.$event", $group->notificationEnabled($event)))>
                            {{ $label }}
                        </label>
                    @endforeach
                    <p class="text-xs text-gray-500">Open rides only applies when a channel is set to Group + open.</p>
                </fieldset>
            @endif
            @if($systemNotificationsConfigured)
                <div class="border-t border-gray-100 dark:border-gray-800 pt-4">
                    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="include_in_system_notifications" value="1" @checked(old('include_in_system_notifications', $group->include_in_system_notifications))>
                        <span>
                            Also send group notifications to site-wide Discord/Matrix
                            <span class="block text-xs text-amber-600">Group-only content may become visible in site-wide rooms.</span>
                        </span>
                    </label>
                </div>
            @endif
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Save</button>
        </form>

        <section class="mt-8 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Group logo</h2>
            <div class="mb-4">
                @include('groups.partials.logo', ['group' => $group, 'size' => 'w-16 h-16'])
            </div>
            <form method="POST" action="{{ route('groups.logo.update', $group) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                @csrf
                <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" required class="text-sm">
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg">Upload logo</button>
            </form>
            @error('logo')
                <p class="mt-1 text-red-600 text-sm">{{ $message }}</p>
            @enderror
            @if($group->logo_path)
                <form method="POST" action="{{ route('groups.logo.destroy', $group) }}" class="mt-3">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 hover:underline">Remove logo</button>
                </form>
            @endif
        </section>

        <section class="mt-8 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-red-200 dark:border-red-900 p-6">
            <h2 class="text-lg font-semibold text-red-700 dark:text-red-300 mb-2">Delete group</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Choose what happens to routes created in this group. Routes made public are no longer group-only.</p>
            <form method="POST" action="{{ route('groups.destroy', $group) }}" class="space-y-3">
                @csrf
                @method('DELETE')
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Route handling</label>
                    <select name="deletion_strategy" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="release_content">Make all group routes public</option>
                        <option value="delete_with_group">Delete all group routes and rides with the group</option>
                    </select>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="confirmed" value="1" required>
                    I understand this will delete the group.
                </label>
                <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-lg font-medium hover:bg-red-700">Delete group</button>
            </form>
        </section>
    </div>
</x-app-layout>
