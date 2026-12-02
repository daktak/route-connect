<?php

namespace App\Policies;

use App\Models\RideComment;
use App\Models\User;

class RideCommentPolicy
{
    public function update(User $user, RideComment $comment): bool
    {
        return $comment->user_id === $user->id;
    }

    public function delete(User $user, RideComment $comment): bool
    {
        return $comment->user_id === $user->id || $user->isAdmin();
    }
}
