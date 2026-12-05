<?php

namespace App\Providers;

use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\RideInvitation;
use App\Models\Route;
use App\Models\RouteComment;
use App\Models\User;
use App\Policies\CommentPolicy;
use App\Policies\GroupInvitationPolicy;
use App\Policies\GroupMemberPolicy;
use App\Policies\GroupPolicy;
use App\Policies\RideCommentPolicy;
use App\Policies\RideInvitationPolicy;
use App\Policies\RidePolicy;
use App\Policies\RoutePolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        Route::class => RoutePolicy::class,
        GroupRide::class => RidePolicy::class,
        RouteComment::class => CommentPolicy::class,
        RideComment::class => RideCommentPolicy::class,
        User::class => UserPolicy::class,
        Group::class => GroupPolicy::class,
        GroupMember::class => GroupMemberPolicy::class,
        GroupInvitation::class => GroupInvitationPolicy::class,
        RideInvitation::class => RideInvitationPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();

        Gate::before(fn ($user) => $user?->isAdmin() ? true : null);
    }
}
