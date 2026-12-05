<?php

namespace App\Policies;

use App\Models\Route;
use App\Models\User;
use App\Services\GroupPermissionService;

class RoutePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(?User $user, Route $route): bool
    {
        return app(GroupPermissionService::class)->canViewRoute($user, $route);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Route $route): bool
    {
        if ($route->user_id === $user->id || $user->isAdmin() || $user->hasPermission('route.update')) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, 'route.update', $route->group);
    }

    public function delete(User $user, Route $route): bool
    {
        if ($route->user_id === $user->id || $user->isAdmin() || $user->hasPermission('route.delete')) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, 'route.delete', $route->group);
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
