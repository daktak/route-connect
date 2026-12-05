<?php

namespace App\Policies;

use App\Models\Route;
use App\Models\User;
use App\Services\GroupPermissionService;
use App\Support\AppPermissions;
use App\Support\AppPermissions;

class RoutePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(?User $user, Route $route): bool
    {
        if (! app(GroupPermissionService::class)->canViewRoute($user, $route)) {
            return false;
        }

        if ($route->group_id === null) {
            return true;
        }

        return app(GroupPermissionService::class)->can($user, AppPermissions::ROUTE_VIEW, $route->group);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Route $route): bool
    {
        if ($route->user_id === $user->id || $user->isAdmin() || $user->hasPermission(AppPermissions::ROUTE_UPDATE)) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, AppPermissions::ROUTE_UPDATE, $route->group);
    }

    public function delete(User $user, Route $route): bool
    {
        if ($route->user_id === $user->id || $user->isAdmin() || $user->hasPermission(AppPermissions::ROUTE_DELETE)) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, AppPermissions::ROUTE_DELETE, $route->group);
    }

    public function download(?User $user, Route $route): bool
    {
        return $this->view($user, $route);
    }

    public function rate(User $user, Route $route): bool
    {
        return app(GroupPermissionService::class)->canRateRoute($user, $route);
    }

    public function comment(User $user, Route $route): bool
    {
        return app(GroupPermissionService::class)->canCommentOnRoute($user, $route);
    }

    public function createComment(User $user, Route $route): bool
    {
        return $this->comment($user, $route);
    }
}
