<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800 dark:text-gray-200">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-green-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>
<!--
        <div>
            <x-input-label for="phone" :value="__('Phone Number')" />
            <x-text-input id="phone" name="phone" type="tel" class="mt-1 block w-full" :value="old('phone', $user->phone)" autocomplete="tel" />
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </div>

        <div>
            <x-input-label for="emergency_contact_name" :value="__('Emergency Contact Name')" />
            <x-text-input id="emergency_contact_name" name="emergency_contact_name" type="text" class="mt-1 block w-full" :value="old('emergency_contact_name', $user->emergency_contact_name)" autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('emergency_contact_name')" />
        </div>

        <div>
            <x-input-label for="emergency_contact_phone" :value="__('Emergency Contact Phone')" />
            <x-text-input id="emergency_contact_phone" name="emergency_contact_phone" type="tel" class="mt-1 block w-full" :value="old('emergency_contact_phone', $user->emergency_contact_phone)" autocomplete="tel" />
            <x-input-error class="mt-2" :messages="$errors->get('emergency_contact_phone')" />
        </div>
-->

        @if($emailNotificationsAvailable ?? false)
            <div x-data="{ emailEnabled: {{ old('email_notifications', $user->email_notifications) ? 'true' : 'false' }} }" class="space-y-6">
                <div>
                    <x-input-label for="email_notifications" :value="__('Email Notifications')" />
                    <input type="hidden" name="email_notifications" value="0">
                    <div class="mt-1 flex items-center gap-2">
                        <input type="checkbox" name="email_notifications" id="email_notifications" value="1" x-model="emailEnabled" class="rounded border-gray-300 text-primary focus:ring-primary">
                        <label for="email_notifications" class="text-sm text-gray-700 dark:text-gray-300">{{ __('Receive email notifications') }}</label>
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('email_notifications')" />
                </div>

                <div x-show="emailEnabled" x-cloak>
                    <x-input-label :value="__('What to receive instantly')" />
                    <input type="hidden" name="email_categories_submitted" value="1" :disabled="!emailEnabled">
                    <div class="mt-2 space-y-2">
                        @foreach($emailCategories as $category => $label)
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input type="checkbox" name="email_categories[]" value="{{ $category }}" class="rounded border-gray-300 text-primary focus:ring-primary" :disabled="!emailEnabled" @checked(in_array($category, old('email_categories', $emailPreferences->filter()->keys()->all()), true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Selected categories are sent instantly.</p>
                    <x-input-error class="mt-2" :messages="$errors->get('email_categories')" />
                </div>

                @php
                    $dailyDigestTime = \Carbon\Carbon::createFromTime((int) config('notifications.email_digest.daily_hour', 4))->format('g:i A');
                    $weeklyDigestDay = ucfirst((string) config('notifications.email_digest.weekly_day', 'friday'));
                    $weeklyDigestTime = \Carbon\Carbon::createFromTime((int) config('notifications.email_digest.weekly_hour', 4))->format('g:i A');
                    $digestTimezone = config('notifications.email_digest.timezone', config('app.timezone'));
                @endphp
                <div x-show="emailEnabled" x-cloak>
                    <x-input-label for="email_digest_frequency" :value="__('Email digest')" />
                    <select id="email_digest_frequency" name="email_digest_frequency" :disabled="!emailEnabled" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="none" @selected(old('email_digest_frequency', $emailDigestFrequency) === 'none')>Off - no digest</option>
                        <option value="daily" @selected(old('email_digest_frequency', $emailDigestFrequency) === 'daily')>Daily digest - all notifications at {{ $dailyDigestTime }}</option>
                        <option value="weekly" @selected(old('email_digest_frequency', $emailDigestFrequency) === 'weekly')>Weekly digest - all notifications {{ $weeklyDigestDay }} at {{ $weeklyDigestTime }}</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Digest times use {{ $digestTimezone }}.</p>
                    <x-input-error class="mt-2" :messages="$errors->get('email_digest_frequency')" />
                </div>
            </div>
        @endif

        @if($pushNotificationsAvailable ?? false)
            <div x-data="pushNotificationSettings({{ old('push_notifications', $user->push_notifications) ? 'true' : 'false' }})" class="space-y-6">
                <div>
                    <x-input-label for="push_notifications" :value="__('Browser Push Notifications')" />
                    <input type="hidden" name="push_notifications" value="0">
                    <div class="mt-1 flex items-center gap-2">
                        <input type="checkbox" name="push_notifications" id="push_notifications" value="1" x-model="pushEnabled" class="rounded border-gray-300 text-primary focus:ring-primary">
                        <label for="push_notifications" class="text-sm text-gray-700 dark:text-gray-300">{{ __('Receive browser push notifications') }}</label>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Push notifications can arrive even when the site is closed.</p>
                    <x-input-error class="mt-2" :messages="$errors->get('push_notifications')" />
                </div>

                <div x-show="pushEnabled" x-cloak>
                    <x-input-label :value="__('What to receive as push')" />
                    <input type="hidden" name="push_categories_submitted" value="1" :disabled="!pushEnabled">
                    <div class="mt-2 space-y-2">
                        @foreach($emailCategories as $category => $label)
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input type="checkbox" name="push_categories[]" value="{{ $category }}" class="rounded border-gray-300 text-primary focus:ring-primary" :disabled="!pushEnabled" @checked(in_array($category, old('push_categories', $pushPreferences->filter()->keys()->all()), true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('push_categories')" />
                </div>

                <div x-show="pushEnabled" x-cloak class="rounded-lg border border-gray-200 dark:border-gray-700 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100">This device</p>
                            <p class="text-xs text-gray-500" x-text="statusMessage"></p>
                        </div>
                        <button type="button"
                                @click="toggleDevice()"
                                :disabled="busy || !supported"
                                class="inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50">
                            <span x-text="buttonLabel"></span>
                        </button>
                    </div>
                    <p x-show="error" x-text="error" class="text-xs text-red-600"></p>
                </div>
            </div>
        @endif

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600 dark:text-gray-400"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
