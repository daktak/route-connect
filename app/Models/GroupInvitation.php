<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GroupInvitation extends Model
{
    protected $fillable = [
        'group_id', 'user_id', 'email', 'role_id', 'invited_by', 'token', 'expires_at', 'accepted_at', 'declined_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null
            && $this->declined_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function inviteeEmail(): ?string
    {
        return $this->email ?: $this->user?->email;
    }

    public function matchesUser(User $user): bool
    {
        if ($this->user_id !== null) {
            return $this->user_id === $user->id;
        }

        return $this->email !== null && strcasecmp($this->email, $user->email) === 0;
    }

    public static function generateToken(): string
    {
        return Str::random(48);
    }
}
