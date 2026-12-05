<?php

namespace App\Policies;

use App\Models\Route;
use App\Models\RouteComment;
use App\Models\User;
use App\Services\GroupPermissionService;

class CommentPolicy
{
    public function create(User $user, Route $route): bool
    {
        return app(GroupPermissionService::class)->canCreateRouteComment($user, $route);
    }

    public function update(User $user, RouteComment $comment): bool
    {
        $route = $comment->route;

        if ($route === null || ! app(RoutePolicy::class)->view($user, $route)) {
            return false;
        }

        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('route.comment.update')) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user);
    }

    public function delete(User $user, RouteComment $comment): bool
    {
        $route = $comment->route;

        if ($route === null || ! app(RoutePolicy::class)->view($user, $route)) {
            return false;
        }

        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('route.comment.delete')) {
            return true;
        }

        return $route->group_id !== null
            && $route->group
            && $route->group->isAdmin($user);
    }
}
