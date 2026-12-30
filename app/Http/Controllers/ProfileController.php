<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\EmailNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        $groupMemberships = config('groups.enabled', true)
            ? $user->groupMemberships()
                ->with(['group', 'role'])
                ->whereHas('group')
                ->get()
                ->sortBy(fn ($membership) => $membership->group->name)
                ->values()
            : collect();

        $emailNotificationsAvailable = app(EmailNotificationService::class)->available();
        $emailCategories = config('notifications.email_categories');
        $storedEmailPreferences = $user->emailNotificationPreferences()->pluck('enabled', 'category');
        $emailPreferences = collect(array_keys(config('notifications.email_categories')))
            ->mapWithKeys(fn ($category) => [
                $category => $storedEmailPreferences->has($category)
                    ? (bool) $storedEmailPreferences->get($category)
                    : (bool) config("notifications.email_defaults.{$category}", false),
            ]);

        $pushNotificationsAvailable = (bool) config('notifications.push_enabled', false);
        $storedPushPreferences = $user->pushNotificationPreferences()->pluck('enabled', 'category');
        $pushPreferences = collect(array_keys(config('notifications.email_categories')))
            ->mapWithKeys(fn ($category) => [
                $category => $storedPushPreferences->has($category)
                    ? (bool) $storedPushPreferences->get($category)
                    : (bool) config("notifications.push_defaults.{$category}", false),
            ]);

        return view('profile.edit', [
            'user' => $user,
            'groupMemberships' => $groupMemberships,
            'emailNotificationsAvailable' => $emailNotificationsAvailable,
            'emailCategories' => $emailCategories,
            'emailPreferences' => $emailPreferences,
            'emailDigestFrequency' => $user->emailDigestFrequency(),
            'pushNotificationsAvailable' => $pushNotificationsAvailable,
            'pushPreferences' => $pushPreferences,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $pushNotificationsAvailable = (bool) config('notifications.push_enabled', false);

        if (! $pushNotificationsAvailable) {
            unset($validated['push_notifications']);
        }

        $request->user()->fill($validated);

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if (app(EmailNotificationService::class)->available() && $request->boolean('email_categories_submitted')) {
            $selected = $request->input('email_categories', []);

            foreach (array_keys(config('notifications.email_categories')) as $category) {
                $request->user()->emailNotificationPreferences()->updateOrCreate(
                    ['category' => $category],
                    ['enabled' => in_array($category, $selected, true)]
                );
            }
        }

        if ($pushNotificationsAvailable && $request->boolean('push_categories_submitted')) {
            $selected = $request->input('push_categories', []);

            foreach (array_keys(config('notifications.email_categories')) as $category) {
                $request->user()->pushNotificationPreferences()->updateOrCreate(
                    ['category' => $category],
                    ['enabled' => in_array($category, $selected, true)]
                );
            }
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
