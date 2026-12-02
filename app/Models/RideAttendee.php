<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideAttendee extends Model
{
    use HasFactory;

    protected $fillable = [
        'group_ride_id',
        'user_id',
        'ride_version',
        'status',
        'note',
        'start_meeting_point_id',
    ];

    protected $casts = [
        'ride_version' => 'integer',
        'joined_at' => 'datetime',
    ];

    public function groupRide(): BelongsTo
    {
        return $this->belongsTo(GroupRide::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function startMeetingPoint(): BelongsTo
    {
        return $this->belongsTo(RideMeetingPoint::class, 'start_meeting_point_id');
    }

    public function startMeetingPointKey(): string
    {
        return $this->start_meeting_point_id === null
            ? 'primary'
            : 'ride_meeting_point:' . $this->start_meeting_point_id;
    }

    public function startMeetingPointLabel(): string
    {
        if ($this->start_meeting_point_id === null) {
            return $this->groupRide?->meeting_point_name ?: 'Ride start';
        }

        return $this->startMeetingPoint?->name ?: 'Meeting point';
    }

    public function isCurrentVersion(): bool
    {
        return $this->ride_version === $this->groupRide?->version;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'confirmed' => "I'm In",
            'tentative' => 'Maybe',
            'declined' => "Can't Make It",
            default => $this->status,
        };
    }
}
