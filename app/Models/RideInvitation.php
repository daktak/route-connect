<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RideInvitation extends Model
{
    protected $fillable = [
        'group_ride_id', 'user_id', 'invited_by', 'token', 'accepted_at', 'declined_at',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
    ];

    public function ride(): BelongsTo
    {
        return $this->belongsTo(GroupRide::class, 'group_ride_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->declined_at === null;
    }

    public static function generateToken(): string
    {
        return Str::random(48);
    }
}
