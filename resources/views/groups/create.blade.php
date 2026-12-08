<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Create group</h1>
    </x-slot>

    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <form
            method="POST"
            action="{{ route('groups.store') }}"
            enctype="multipart/form-data"
            x-data="{
                matrixMode: @js(old('matrix_notifications_mode', 'group')),
                discordMode: @js(old('discord_notifications_mode', 'group')),
                matrixRoom: @js(old('matrix_room_id', '')),
                discordWebhook: @js(old('discord_webhook_url', '')),
                showName: {{ old('show_group_name_to_nonmembers', true) ? 'true' : 'false' }}
            }"
            class="space-y-4 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6"
        >
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name *</label>
                <input type="text" name="name" value="{{ old('name') }}" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                @error('name')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug</label>
                <input type="text" name="slug" value="{{ old('slug') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                @error('slug')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-lg">{{ old('description') }}</textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group link</label>
                <input type="url" name="external_url" value="{{ old('external_url') }}" placeholder="https://chat.whatsapp.com/..." class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                @error('external_url')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Logo</label>
                <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" class="text-sm">
                @error('logo')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Who can join?</label>
                    <select name="join_policy" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="open" @selected(old('join_policy') === 'open')>Open - anyone can join</option>
                        <option value="request" @selected(old('join_policy') === 'request')>Request - admin approves</option>
                        <option value="invite" @selected(old('join_policy', 'invite') === 'invite')>Invite only</option>
                    </select>
                    <p class="mt-1 text-xs text-amber-600" x-show="!showName" x-cloak>Hidden group names are invite only.</p>
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="show_group_name_to_nonmembers" value="1" x-model="showName" @checked(old('show_group_name_to_nonmembers', true))>
                        Show group name to non-members
                    </label>
                </div>
            </div>

            @if($canAssignFirstAdmin)
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">First group admin *</label>
                    <select name="first_group_admin_user_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                        @endforeach
                    </select>
                    @error('first_group_admin_user_id')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
                </div>
            @endif

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">Group permissions</legend>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_comments" value="1" @checked(old('allow_route_comments', true))> Route comments</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_ride_comments" value="1" @checked(old('allow_ride_comments', true))> Ride comments</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_ratings" value="1" @checked(old('allow_route_ratings', true))> Route ratings</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_ride_creation" value="1" @checked(old('allow_group_ride_creation', true))> Group ride creation</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_route_creation" value="1" @checked(old('allow_group_route_creation', true))> Group route creation</label>
            </fieldset>

            @if($matrixConfigured)
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix room ID</label>
                    <input type="text" name="matrix_room_id" x-model="matrixRoom" value="{{ old('matrix_room_id') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div x-show="matrixRoom.trim() !== ''" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix notifications</label>
                    <select name="matrix_notifications_mode" x-model="matrixMode" :disabled="matrixRoom.trim() === ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="group">Group only</option>
                        <option value="group_and_open">Group + open</option>
                    </select>
                </div>
            @endif

            @if($discordConfigured)
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Discord webhook URL</label>
                    <input type="url" name="discord_webhook_url" x-model="discordWebhook" value="{{ old('discord_webhook_url') }}" placeholder="https://discord.com/api/webhooks/..." class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @error('discord_webhook_url')<p class="mt-1 text-red-600 text-sm">{{ $message }}</p>@enderror
                </div>
                <div x-show="discordWebhook.trim() !== ''" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Discord notifications</label>
                    <select name="discord_notifications_mode" x-model="discordMode" :disabled="discordWebhook.trim() === ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="group">Group only</option>
                        <option value="group_and_open">Group + open</option>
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
                            @if($event === $openRidesEvent) x-show="(matrixRoom.trim() !== '' && matrixMode === 'group_and_open') || (discordWebhook.trim() !== '' && discordMode === 'group_and_open')" x-cloak @endif
                        >
                            <input type="checkbox" name="notification_settings[{{ $event }}]" value="1" @checked(old("notification_settings.$event", true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
            @endif

            @if($systemNotificationsConfigured)
                <div class="border-t border-gray-100 dark:border-gray-800 pt-4">
                    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="include_in_system_notifications" value="1" @checked(old('include_in_system_notifications'))>
                        <span>
                            Also send group notifications to site-wide Discord/Matrix
                            <span class="block text-xs text-amber-600">Group-only content may become visible in site-wide rooms.</span>
                        </span>
                    </label>
                </div>
            @endif

            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Create group</button>
        </form>
    </div>
</x-app-layout>
