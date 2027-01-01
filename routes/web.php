<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FeatureController;
use App\Http\Controllers\GpxController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupInvitationController;
use App\Http\Controllers\GroupJoinController;
use App\Http\Controllers\GroupLogoController;
use App\Http\Controllers\GroupMemberController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\RideAttendeeController;
use App\Http\Controllers\RideCalendarController;
use App\Http\Controllers\RideCommentController;
use App\Http\Controllers\RideController;
use App\Http\Controllers\RideInvitationController;
use App\Http\Controllers\RideRouteVoteController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\RoutePreferenceController;
use Illuminate\Support\Facades\Route;

// Home redirects to group rides
Route::get('/', function () {
    return redirect()->route('rides.index');
});

// Breeze posts-auth redirect target
Route::get('/dashboard', function () {
    return redirect()->route('rides.index');
})->name('dashboard');

// Routes
Route::get('/routes', [RouteController::class, 'index'])->name('routes.index');
Route::get('/routes/map', [RouteController::class, 'map'])->name('routes.map');
Route::get('/routes/{route}/geometry', [RouteController::class, 'geometry'])->name('routes.geometry')->middleware('auth');
Route::get('/routes/create', [RouteController::class, 'create'])->name('routes.create')->middleware('auth');
Route::post('/routes', [RouteController::class, 'store'])->name('routes.store')->middleware('auth');
Route::get('/routes/{route}/download', [RouteController::class, 'download'])->name('routes.download');
Route::get('/routes/{route}', [RouteController::class, 'show'])->name('routes.show');
Route::get('/routes/{route}/edit', [RouteController::class, 'edit'])->name('routes.edit')->middleware('auth');
Route::put('/routes/{route}', [RouteController::class, 'update'])->name('routes.update')->middleware('auth');
Route::delete('/routes/{route}', [RouteController::class, 'destroy'])->name('routes.destroy')->middleware('auth');

// Route Preferences
Route::put('/preferences/route-filters', [RoutePreferenceController::class, 'updateFilters'])->name('preferences.route-filters')->middleware('auth');
Route::put('/preferences/route-view-mode', [RoutePreferenceController::class, 'updateViewMode'])->name('preferences.route-view-mode')->middleware('auth');
Route::put('/preferences/theme', [RoutePreferenceController::class, 'updateTheme'])->name('preferences.theme')->middleware('auth');

// Route Ratings
Route::post('/routes/{route}/rate', [RatingController::class, 'store'])->name('routes.rate')->middleware('auth');

// Ride Comments
Route::post('/rides/{ride}/comments', [RideCommentController::class, 'store'])->name('rides.comments.store')->middleware('auth');
Route::put('/ride-comments/{rideComment}', [RideCommentController::class, 'update'])->name('ride-comments.update')->middleware('auth');
Route::delete('/ride-comments/{rideComment}', [RideCommentController::class, 'destroy'])->name('ride-comments.destroy')->middleware('auth');

// Route Comments
Route::post('/routes/{route}/comments', [CommentController::class, 'store'])->name('routes.comments.store')->middleware('auth');
Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update')->middleware('auth');
Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy')->middleware('auth');

// Route Features
Route::post('/routes/{route}/features', [FeatureController::class, 'store'])->name('routes.features.store')->middleware('auth');
Route::delete('/features/{feature}', [FeatureController::class, 'destroy'])->name('features.destroy')->middleware('auth');

// Group Rides
Route::get('/rides', [RideController::class, 'index'])->name('rides.index');
Route::get('/rides/create', [RideController::class, 'create'])->name('rides.create')->middleware('auth');
Route::post('/rides', [RideController::class, 'store'])->name('rides.store')->middleware('auth');
Route::get('/rides/{ride}', [RideController::class, 'show'])->name('rides.show');
Route::get('/rides/{ride}/edit', [RideController::class, 'edit'])->name('rides.edit')->middleware('auth');
Route::put('/rides/{ride}', [RideController::class, 'update'])->name('rides.update')->middleware('auth');
Route::delete('/rides/{ride}', [RideController::class, 'destroy'])->name('rides.destroy')->middleware('auth');

// Ride Calendar
Route::get('/rides/{ride}/calendar', [RideCalendarController::class, 'show'])->name('rides.calendar')->middleware('auth');

// Ride Attendees
Route::post('/rides/{ride}/join', [RideAttendeeController::class, 'join'])->name('rides.join')->middleware('auth');
Route::put('/rides/{ride}/start-meeting-point', [RideAttendeeController::class, 'updateStartMeetingPoint'])->name('rides.start-meeting-point')->middleware('auth');
Route::delete('/rides/{ride}/leave', [RideAttendeeController::class, 'leave'])->name('rides.leave')->middleware('auth');
Route::get('/rides/{ride}/attendee-status', [RideAttendeeController::class, 'status'])->name('rides.attendee.status')->middleware('auth');

// Ride Route Votes
Route::post('/rides/{ride}/vote', [RideRouteVoteController::class, 'store'])->name('rides.vote')->middleware('auth');

// Ride invitations
Route::middleware('auth')->group(function () {
    Route::post('/rides/{ride}/invitations', [RideInvitationController::class, 'store'])->name('rides.invitations.store');
    Route::delete('/rides/{ride}/invitations/{invitation}', [RideInvitationController::class, 'destroy'])->name('rides.invitations.destroy');
    Route::get('/ride-invitations/{invitation}/accept', [RideInvitationController::class, 'showAccept'])->name('ride-invitations.accept.show');
    Route::post('/ride-invitations/{invitation}/accept', [RideInvitationController::class, 'accept'])->name('ride-invitations.accept');
    Route::post('/ride-invitations/{invitation}/decline', [RideInvitationController::class, 'decline'])->name('ride-invitations.decline');
});

// User groups
if (config('groups.enabled', true)) {
    Route::middleware('auth')->group(function () {
        Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
        Route::get('/groups/create', [GroupController::class, 'create'])->name('groups.create');
        Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
        Route::get('/groups/{group}', [GroupController::class, 'show'])->name('groups.show');
        Route::post('/groups/{group}/join', [GroupJoinController::class, 'join'])->name('groups.join');
        Route::post('/groups/{group}/join-request', [GroupJoinController::class, 'request'])->name('groups.join-request');
        Route::get('/groups/{group}/join-requests', [GroupJoinController::class, 'index'])->name('groups.join-requests.index');
        Route::post('/groups/{group}/join-requests/{joinRequest}/approve', [GroupJoinController::class, 'approve'])->name('groups.join-requests.approve');
        Route::post('/groups/{group}/join-requests/{joinRequest}/decline', [GroupJoinController::class, 'decline'])->name('groups.join-requests.decline');
        Route::get('/groups/{group}/edit', [GroupController::class, 'edit'])->name('groups.edit');
        Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
        Route::patch('/groups/{group}', [GroupController::class, 'update']);
        Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
        Route::post('/groups/{group}/logo', [GroupLogoController::class, 'update'])->name('groups.logo.update');
        Route::delete('/groups/{group}/logo', [GroupLogoController::class, 'destroy'])->name('groups.logo.destroy');

        Route::get('/groups/{group}/members', [GroupMemberController::class, 'index'])->name('groups.members.index');
        Route::post('/groups/{group}/members', [GroupMemberController::class, 'store'])->name('groups.members.store');
        Route::patch('/groups/{group}/members/{member}', [GroupMemberController::class, 'update'])->name('groups.members.update');
        Route::delete('/groups/{group}/members/{member}', [GroupMemberController::class, 'destroy'])->name('groups.members.destroy');
        Route::delete('/groups/{group}/leave', [GroupMemberController::class, 'leave'])->name('groups.leave');

        Route::post('/groups/{group}/invitations', [GroupInvitationController::class, 'store'])->name('groups.invitations.store');
        Route::delete('/groups/{group}/invitations/{invitation}', [GroupInvitationController::class, 'destroy'])->name('groups.invitations.destroy');
        Route::get('/group-invitations', [GroupInvitationController::class, 'index'])->name('group-invitations.index');
        Route::get('/group-invitations/my', [GroupInvitationController::class, 'myInvitations'])->name('group-invitations.my');
        Route::get('/group-invitations/{invitation}/accept', [GroupInvitationController::class, 'showAccept'])->name('group-invitations.accept.show');
        Route::post('/group-invitations/{invitation}/accept', [GroupInvitationController::class, 'accept'])->name('group-invitations.accept');
        Route::post('/group-invitations/{invitation}/decline', [GroupInvitationController::class, 'decline'])->name('group-invitations.decline');
    });
}

// Admin - User management
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
});

// Notifications
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index')->middleware('auth');
Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read')->middleware('auth');
Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all')->middleware('auth');
Route::delete('/notifications', [NotificationController::class, 'clearAll'])->name('notifications.clear-all')->middleware('auth');
Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy')->middleware('auth');

// Push notifications
Route::middleware('auth')->group(function () {
    Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'vapidPublicKey'])->name('push.vapid-public-key')->middleware('throttle:60,1');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store')->middleware('throttle:30,1');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy')->middleware('throttle:30,1');
});

// PWA Web Share Target fallback (primary handling is in the service worker)
Route::post('/share-target/routes', function () {
    return redirect()->route('routes.create');
})->name('share-target.routes');

// GPX API
Route::post('/api/routes/parse-gpx', [GpxController::class, 'parse'])->name('api.routes.parse-gpx');

// Profile (Breeze)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
