<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Edit {{ $group->name }}</h1>
    </x-slot>

    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <form method="POST" action="{{ route('groups.update', $group) }}" class="space-y-4 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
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
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">Permissions</legend>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_comments" value="1" @checked(old('allow_route_comments', $group->hasPermission('allow_route_comments')))> Route comments</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_route_ratings" value="1" @checked(old('allow_route_ratings', $group->hasPermission('allow_route_ratings')))> Route ratings</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_ride_creation" value="1" @checked(old('allow_group_ride_creation', $group->hasPermission('allow_group_ride_creation')))> Group ride creation</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="allow_group_route_creation" value="1" @checked(old('allow_group_route_creation', $group->hasPermission('allow_group_route_creation')))> Group route creation</label>
            </fieldset>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix room ID</label>
                <input type="text" name="matrix_room_id" value="{{ old('matrix_room_id', $group->matrix_room_id) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Matrix notifications</label>
                <select name="matrix_notifications_mode" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    <option value="group" @selected(old('matrix_notifications_mode', $group->matrix_notifications_mode) === 'group')>Group only</option>
                    <option value="group_and_open" @selected(old('matrix_notifications_mode', $group->matrix_notifications_mode) === 'group_and_open')>Group + open</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Save</button>
        </form>
    </div>
</x-app-layout>
