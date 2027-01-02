<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class GroupRide extends Model
{
    use HasFactory;

    protected $fillable = [
        'route_id',
        'organizer_id',
        'title',
        'description',
        'ride_date',
        'timezone',
        'meeting_point_lat',
        'meeting_point_lng',
        'meeting_point_name',
        'max_participants',
        'status',
        'version',
        'recurrence_series_id',
        'recurrence_rule',
        'recurrence_index',
        'group_id',
        'visibility',
    ];

    protected $casts = [
        'ride_date' => 'datetime',
        'meeting_point_lat' => 'decimal:8',
        'meeting_point_lng' => 'decimal:8',
        'max_participants' => 'integer',
        'version' => 'integer',
        'reminder_sent_at' => 'datetime',
        'recurrence_rule' => 'array',
        'recurrence_index' => 'integer',
    ];

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(RideAttendee::class)->with('user');
    }

    public function routeOptions(): HasMany
    {
        return $this->hasMany(GroupRideRouteOption::class)->orderBy('sort_order');
    }

    public function meetingPoints(): HasMany
    {
        return $this->hasMany(RideMeetingPoint::class)->orderBy('sort_order');
    }

    public function hasMultipleMeetingPoints(): bool
    {
        return $this->meetingPoints->isNotEmpty();
    }

    public function allMeetingPoints(): Collection
    {
        $timezone = $this->timezoneName();
        $rideStart = $this->ride_date->copy()->timezone($timezone);

        $primary = [
            'key' => 'primary',
            'id' => null,
            'is_primary' => true,
            'name' => $this->meeting_point_name,
            'label' => $this->meeting_point_name ?: 'Ride start',
            'meeting_time' => null,
            'time_label' => $rideStart->format('g:i A'),
            'meeting_at' => $rideStart,
            'lat' => is_numeric($this->meeting_point_lat) ? (float) $this->meeting_point_lat : null,
            'lng' => is_numeric($this->meeting_point_lng) ? (float) $this->meeting_point_lng : null,
            'sort_order' => 0,
        ];

        $additional = $this->meetingPoints->values()->map(function (RideMeetingPoint $point, int $index) use ($timezone) {
            $name = $point->name;
            $meetingAt = $point->timeOn($this->ride_date, $timezone);

            return [
                'key' => 'ride_meeting_point:'.$point->id,
                'id' => $point->id,
                'is_primary' => false,
                'name' => $name,
                'label' => $name ?: 'Meeting point '.($index + 1),
                'meeting_time' => substr($point->meeting_time, 0, 5),
                'time_label' => $meetingAt->format('g:i A'),
                'meeting_at' => $meetingAt,
                'lat' => is_numeric($point->lat) ? (float) $point->lat : null,
                'lng' => is_numeric($point->lng) ? (float) $point->lng : null,
                'sort_order' => $point->sort_order,
            ];
        });

        return collect([$primary])->concat($additional);
    }

    public function seriesRoot(): BelongsTo
    {
        return $this->belongsTo(GroupRide::class, 'recurrence_series_id');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(GroupRide::class, 'recurrence_series_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(RideRouteVote::class);
    }

    public function confirmedAttendees(): HasMany
    {
        return $this->hasMany(RideAttendee::class)
            ->where('status', 'confirmed')
            ->with('user');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RideComment::class, 'ride_id')->whereNull('parent_id')->with('replies')->latest();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(RideInvitation::class);
    }

    public function isAttendee(?int $userId): bool
    {
        if (! $userId) {
            return false;
        }

        return $this->attendees()
            ->where('user_id', $userId)
            ->where('ride_version', $this->version)
            ->where('status', 'confirmed')
            ->exists();
    }

    public function isInvited(?int $userId): bool
    {
        if (! $userId) {
            return false;
        }

        return $this->invitations()->where('user_id', $userId)->exists();
    }

    public function isOpen(): bool
    {
        return ($this->visibility ?: 'open') === 'open';
    }

    public function isGroupOnly(): bool
    {
        return ($this->visibility ?: 'open') === 'group';
    }

    public function isInviteOnly(): bool
    {
        return ($this->visibility ?: 'open') === 'invite_only';
    }

    public function isOpenEvent(): bool
    {
        if (! $this->isOpen() || $this->group_id !== null) {
            return false;
        }

        $route = $this->route;

        return ! $route || $route->isOpenEvent();
    }

    public function getAttendeesCountAttribute(): int
    {
        return $this->confirmedAttendees()
            ->where('ride_version', $this->version)
            ->count();
    }

    public function getIsFullAttribute(): bool
    {
        return $this->max_participants && $this->attendees_count >= $this->max_participants;
    }

    /**
     * The canonical timezone for this ride (location-derived), falling back to
     * the site default when unknown.
     */
    public function timezoneName(): string
    {
        return $this->timezone ?: config('app.default_timezone');
    }

    /**
     * Cross-platform Google Maps link for the ride's meeting point.
     */
    public function meetingPointMapUrl(): ?string
    {
        if (! is_numeric($this->meeting_point_lat) || ! is_numeric($this->meeting_point_lng)) {
            return null;
        }

        $lat = (float) $this->meeting_point_lat;
        $lng = (float) $this->meeting_point_lng;

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode("{$lat},{$lng}");
    }

    /**
     * A ride is locked once it has been completed or cancelled: details can
     * not be edited, members can not join or leave, and non-comment
     * notifications are prevented.
     */
    public function isLocked(): bool
    {
        return in_array($this->status, ['completed', 'cancelled'], true);
    }

    public function hasPassedCompletionTime(): bool
    {
        $durationMinutes = max(0, (int) ($this->leadingRoute()?->estimated_time_min ?? 0));

        return $this->ride_date->copy()->addMinutes($durationMinutes)->lessThanOrEqualTo(now());
    }

    public function getIsPastAttribute(): bool
    {
        return $this->ride_date->isPast();
    }

    public function getRouteOptionsCountAttribute(): int
    {
        if (array_key_exists('route_options_count', $this->attributes)) {
            return (int) $this->attributes['route_options_count'];
        }

        return $this->routeOptions()->count();
    }

    public function hasVoting(): bool
    {
        $count = array_key_exists('route_options_count', $this->attributes)
            ? (int) $this->attributes['route_options_count']
            : $this->routeOptions->count();

        return $count > 1
            && ! in_array($this->status, ['cancelled', 'completed'], true);
    }

    public function voteCounts(): array
    {
        return $this->votes()
            ->where('ride_version', $this->version)
            ->selectRaw('route_id, COUNT(*) as total')
            ->groupBy('route_id')
            ->pluck('total', 'route_id')
            ->toArray();
    }

    public function leadingRouteId(): ?int
    {
        $counts = $this->voteCounts();

        return $this->routeOptions
            ->sortByDesc(fn ($option) => $counts[$option->route_id] ?? 0)
            ->first()?->route_id;
    }

    public function leadingRoute(): ?Route
    {
        $leadingRouteId = $this->leadingRouteId();

        if ($leadingRouteId) {
            $option = $this->routeOptions->firstWhere('route_id', $leadingRouteId);
            if ($option?->route) {
                return $option->route;
            }
        }

        return $this->route;
    }

    public function currentUserVote(?int $userId): ?RideRouteVote
    {
        if (! $userId) {
            return null;
        }

        return $this->votes()
            ->where('user_id', $userId)
            ->where('ride_version', $this->version)
            ->first();
    }

    public function scopeVisibleTo($query, ?User $user = null)
    {
        return $query->where(function ($q) use ($user) {
            $q->where(fn ($q) => $q->where('visibility', 'open')->whereNull('group_rides.group_id'));

            if ($user) {
                $q->orWhere(fn ($q) => $q->where('organizer_id', $user->id)->whereNull('group_rides.group_id'));

                if (config('groups.enabled', true)) {
                    $q->orWhere(function ($q) use ($user) {
                        $q->whereNotNull('group_id')
                            ->whereNotIn('visibility', ['invite_only'])
                            ->whereHas('group.members', fn ($m) => $m->where('user_id', $user->id));
                    });
                }

                $q->orWhere(function ($q) use ($user) {
                    $q->where('visibility', 'invite_only')
                        ->whereNull('group_rides.group_id')
                        ->whereHas('invitations', fn ($i) => $i->where('user_id', $user->id));
                });

                if (config('groups.enabled', true)) {
                    $q->orWhere(function ($q) use ($user) {
                        $q->where('visibility', 'invite_only')
                            ->whereNotNull('group_id')
                            ->whereHas('group.members', fn ($m) => $m->where('user_id', $user->id))
                            ->where(fn ($q) => $q
                                ->where('organizer_id', $user->id)
                                ->orWhereHas('invitations', fn ($i) => $i->where('user_id', $user->id))
                                ->orWhereHas('group.members', fn ($m) => $m->where('user_id', $user->id)->whereHas('role', fn ($r) => $r->where('slug', 'admin'))));
                    });
                }

                if ($user->isAdmin()) {
                    if (config('groups.enabled', true)) {
                        $q->orWhereRaw('1 = 1');
                    } else {
                        $q->orWhereNull('group_rides.group_id');
                    }
                }
            }
        });
    }

    public function scopeUpcoming($query)
    {
        return $query->where('ride_date', '>', now())
            ->whereIn('status', ['planned', 'confirmed'])
            ->orderBy('ride_date');
    }

    public function scopePast($query)
    {
        return $query->where('ride_date', '<=', now())
            ->orderByDesc('ride_date');
    }
}
