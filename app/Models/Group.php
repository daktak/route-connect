<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Group extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'created_by', 'matrix_room_id', 'matrix_notifications_mode', 'show_group_name_to_nonmembers', 'discord_webhook_url', 'discord_notifications_mode', 'include_in_system_notifications', 'join_policy', 'logo_path', 'external_url',
    ];

    protected $casts = [
        'discord_webhook_url' => 'encrypted',
        'show_group_name_to_nonmembers' => 'boolean',
        'include_in_system_notifications' => 'boolean',
    ];

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function logoUrlFor(?User $user): ?string
    {
        return $this->showGroupNameTo($user) ? $this->logoUrl() : null;
    }

    public function logoInitial(): string
    {
        return Str::upper(Str::substr($this->name, 0, 1));
    }

    public function externalLinkLabel(): string
    {
        $host = strtolower((string) parse_url((string) $this->external_url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'whatsapp') => 'WhatsApp',
            str_contains($host, 'discord') => 'Discord',
            str_contains($host, 'matrix') => 'Matrix',
            str_contains($host, 'facebook') => 'Facebook',
            default => $host ?: 'Group link',
        };
    }

    public function externalUrlFor(?User $user): ?string
    {
        return $this->showGroupNameTo($user) ? $this->external_url : null;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')->withPivot(['role_id', 'joined_at'])->withTimestamps();
    }

    public function admins(): HasMany
    {
        return $this->members()->whereHas('role', fn ($q) => $q->where('slug', 'admin'));
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(GroupInvitation::class);
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(GroupJoinRequest::class);
    }

    public function effectiveJoinPolicy(): string
    {
        return $this->show_group_name_to_nonmembers ? ($this->join_policy ?: 'invite') : 'invite';
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'group_permissions')->withPivot('allowed');
    }

    public function notificationSettings(): HasMany
    {
        return $this->hasMany(GroupNotificationSetting::class);
    }

    public function notificationEnabled(string $event): bool
    {
        $setting = $this->relationLoaded('notificationSettings')
            ? $this->notificationSettings->firstWhere('event', $event)
            : $this->notificationSettings()->where('event', $event)->first();

        return $setting?->enabled ?? true;
    }

    public function hasConfiguredNotificationChannel(): bool
    {
        return (bool) $this->discord_webhook_url || (bool) $this->matrix_room_id;
    }

    public function forwardsToSystemNotifications(): bool
    {
        return config('groups.enabled', true)
            && config('groups.system_notifications', false)
            && (bool) $this->include_in_system_notifications;
    }

    public function routes(): HasMany
    {
        return $this->hasMany(Route::class);
    }

    public function rides(): HasMany
    {
        return $this->hasMany(GroupRide::class);
    }

    public function showGroupNameTo(?User $user): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }

        if ($user !== null && $this->isMember($user)) {
            return true;
        }

        if ($user !== null && $this->isAdmin($user)) {
            return true;
        }

        return (bool) $this->show_group_name_to_nonmembers;
    }

    public function nameFor(?User $user): string
    {
        return $this->showGroupNameTo($user) ? $this->name : 'Group name hidden';
    }

    public function isMember(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->members()->where('user_id', $user->id)->exists();
    }

    public function isAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->members()->where('user_id', $user->id)
            ->whereHas('role', fn ($q) => $q->where('slug', 'admin'))
            ->exists();
    }

    public function hasPermission(string $slug): bool
    {
        return $this->permissions()->where('permissions.slug', $slug)
            ->where('group_permissions.allowed', true)
            ->exists();
    }

    public function hasFutureRides(): bool
    {
        return $this->rides()
            ->where('ride_date', '>', now())
            ->whereNotIn('status', ['cancelled'])
            ->exists();
    }

    public function isEmpty(): bool
    {
        return ! $this->hasFutureRides()
            && ! $this->members()->exists()
            && ! $this->routes()->exists()
            && ! $this->rides()->exists()
            && ! $this->invitations()->exists();
    }

    public function matrixNotificationsMode(): string
    {
        return in_array($this->matrix_notifications_mode, ['group', 'group_and_open'], true)
            ? $this->matrix_notifications_mode
            : 'group';
    }

    public function discordNotificationsMode(): string
    {
        return in_array($this->discord_notifications_mode, ['group', 'group_and_open'], true)
            ? $this->discord_notifications_mode
            : 'group';
    }
}
