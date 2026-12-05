<?php

namespace App\Events;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\User;

class RideCommentCreated
{
    public function __construct(public GroupRide $ride, public RideComment $comment, public User $author) {}
}
