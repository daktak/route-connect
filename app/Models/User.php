<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\GroupPermissionService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable(['name', 'email', 'password', 'phone', 'emergency_contact_name', 'emergency_contact_phone', 'email_notifications', 'push_notifications', 'telegram_chat_id', 'route_filters', 'route_view_mode', 'theme', 'email_digest_frequency'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_notifications' => 'boolean',
            'push_notifications' => 'boolean',
            'route_filters' => 'array',
            'email_digest_last_sent_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        if (in_array(strtolower($this->email), config('admin.emails', []), true)) {
            return true;
        }

        return $this->roles()->where('roles.slug', 'app_admin')->exists();
    }

    public function isAppAdmin(): bool
    {
        return $this->isAdmin();
    }

    public function emailNotificationPreferences(): HasMany
    {
        return $this->hasMany(UserEmailNotificationPreference::class);
    }

    public function emailNotificationPreference(string $category): bool
    {
        $preference = $this->emailNotificationPreferences()->where('category', $category)->first();

        return $preference?->enabled ?? (bool) config("notifications.email_defaults.{$category}", false);
    }

    public function wantsEmailCategory(string $category): bool
    {
        return (bool) $this->email_notifications && $this->emailNotificationPreference($category);
    }

    public function emailDigestFrequency(): string
    {
        return in_array($this->email_digest_frequency, ['none', 'daily', 'weekly'], true)
            ? $this->email_digest_frequency
            : 'none';
    }

    public function pushNotificationPreferences(): HasMany
    {
        return $this->hasMany(UserPushNotificationPreference::class);
    }

    public function pushNotificationPreference(string $category): bool
    {
        $preference = $this->pushNotificationPreferences()->where('category', $category)->first();

        return $preference?->enabled ?? (bool) config("notifications.push_defaults.{$category}", false);
    }

    public function wantsPushCategory(string $category): bool
    {
        return (bool) $this->push_notifications && $this->pushNotificationPreference($category);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles()->where('roles.slug', $slug)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roles()->whereHas('permissions', fn ($query) => $query->where('permissions.slug', $permission))->exists();
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_members')->withPivot(['role_id', 'joined_at'])->withTimestamps();
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    public function adminGroups(): BelongsToMany
    {
        return $this->groups()->whereHas('members', fn ($q) => $q->where('user_id', $this->id)->whereHas('role', fn ($r) => $r->where('slug', 'admin')));
    }

    public function groupInvitations(): HasMany
    {
        return $this->hasMany(GroupInvitation::class);
    }

    public function rideInvitations(): HasMany
    {
        return $this->hasMany(RideInvitation::class);
    }

    public function isGroupMember(Group $group): bool
    {
        return $group->isMember($this);
    }

    public function isGroupAdmin(Group $group): bool
    {
        return $group->isAdmin($this);
    }

    public function hasGroupPermission(Group $group, string $permission): bool
    {
        return app(GroupPermissionService::class)->canInGroup($this, $group, $permission);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(Route::class)->latest();
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RouteRating::class)->latest();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RouteComment::class)->latest();
    }

    public function rideComments(): HasMany
    {
        return $this->hasMany(RideComment::class)->latest();
    }

    public function organizedRides(): HasMany
    {
        return $this->hasMany(GroupRide::class, 'organizer_id')->latest('ride_date');
    }

    public function attendedRides(): HasMany
    {
        return $this->hasMany(RideAttendee::class)->with('groupRide.route')->latest('joined_at');
    }

    public function upcomingRides()
    {
        return $this->attendedRides()
            ->whereHas('groupRide', fn ($q) => $q->where('ride_date', '>', now())
                ->whereIn('status', ['planned', 'confirmed']));
    }

    public function getRouteStats()
    {
        return DB::select('SELECT * FROM get_user_route_stats(?)', [$this->id])[0] ?? null;
    }
}
