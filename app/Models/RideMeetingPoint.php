<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideMeetingPoint extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'lat',
        'lng',
        'meeting_time',
        'sort_order',
    ];

    protected $casts = [
        'lat' => 'decimal:8',
        'lng' => 'decimal:8',
        'sort_order' => 'integer',
    ];

    public function groupRide(): BelongsTo
    {
        return $this->belongsTo(GroupRide::class);
    }

    public function mapUrl(): ?string
    {
        if (! is_numeric($this->lat) || ! is_numeric($this->lng)) {
            return null;
        }

        $lat = (float) $this->lat;
        $lng = (float) $this->lng;

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode("{$lat},{$lng}");
    }

    /**
     * Resolve the point's time on a given ride date, rendered in the ride's
     * timezone.
     */
    public function timeOn(Carbon $rideDate, string $timezone): Carbon
    {
        return $rideDate->copy()->timezone($timezone)->setTimeFromTimeString($this->meeting_time);
    }
}
