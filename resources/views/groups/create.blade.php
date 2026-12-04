<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Create group</h1>
    </x-slot>

    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <form method="POST" action="{{ route('groups.store') }}" class="space-y-4 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-100 dark:border-gray-800 p-6">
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
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-medium hover:bg-primary-hover">Create group</button>
        </form>
    </div>
</x-app-layout>
