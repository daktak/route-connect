<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Route extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'gpx_data',
        'geometry',
        'distance_km',
        'elevation_gain_m',
        'estimated_time_min',
        'difficulty',
        'is_public',
        'gpx_file_path',
        'external_url',
        'group_id',
        'visibility',
    ];

    protected $casts = [
        'gpx_data' => 'array',
        'surface_breakdown' => 'array',
        'surface_profile' => 'array',
        'distance_km' => 'decimal:2',
        'elevation_gain_m' => 'integer',
        'estimated_time_min' => 'integer',
        'gravel_pct' => 'decimal:2',
        'surface_analyzed_at' => 'datetime',
        'is_public' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function features(): HasMany
    {
        return $this->hasMany(RouteFeature::class)->orderBy('sort_order');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RouteRating::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RouteComment::class)->whereNull('parent_id')->with('replies')->latest();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function groupRides(): HasMany
    {
        return $this->hasMany(GroupRide::class)->latest('ride_date');
    }

    public function upcomingRides(): HasMany
    {
        return $this->hasMany(GroupRide::class)
            ->where('ride_date', '>', now())
            ->whereIn('status', ['planned', 'confirmed'])
            ->orderBy('ride_date');
    }

    public function avgRatingModel(): HasOne
    {
        return $this->hasOne(RouteAvgRating::class, 'route_id');
    }

    public function hasSurfaceData(): bool
    {
        return ! empty($this->surface_breakdown);
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true)->where('visibility', 'public')->whereNull('group_id');
    }

    public function scopeVisibleTo($query, ?User $user = null)
    {
        return $query->where(function ($q) use ($user) {
            $q->where(fn ($q) => $q->where('visibility', 'public')->where('is_public', true)->whereNull('routes.group_id'));

            if ($user) {
                $q->orWhere(fn ($q) => $q->where('routes.user_id', $user->id)->whereNull('routes.group_id'));

                if (config('groups.enabled', true)) {
                    $q->orWhere(function ($q) use ($user) {
                        $q->whereNotNull('routes.group_id')
                            ->whereHas('group.members', fn ($m) => $m->where('user_id', $user->id));
                    });
                }

                if ($user->isAdmin()) {
                    if (config('groups.enabled', true)) {
                        $q->orWhereRaw('1 = 1');
                    } else {
                        $q->orWhereNull('routes.group_id');
                    }
                }
            }
        });
    }

    public function isPublic(): bool
    {
        return ($this->visibility ?: ($this->is_public ? 'public' : 'private')) === 'public' && (bool) $this->is_public;
    }

    public function isGroupOnly(): bool
    {
        return ($this->visibility ?: 'public') === 'group';
    }

    public function isOpenEvent(): bool
    {
        if ($this->isGroupOnly() || $this->group_id !== null) {
            return false;
        }

        if ($this->visibility) {
            return $this->visibility === 'public' && (bool) $this->is_public;
        }

        return $this->is_public !== false;
    }

    public function groupOnlyGroup(): ?Group
    {
        return $this->isGroupOnly() ? $this->group : null;
    }

    public function scopeByDifficulty($query, $difficulty)
    {
        return $query->where('difficulty', $difficulty);
    }

    public function scopeByDistanceRange($query, $min = null, $max = null)
    {
        if ($min) {
            $query->where('distance_km', '>=', $min);
        }
        if ($max) {
            $query->where('distance_km', '<=', $max);
        }

        return $query;
    }

    public function scopeByElevationRange($query, $min = null, $max = null)
    {
        if ($min) {
            $query->where('elevation_gain_m', '>=', $min);
        }
        if ($max) {
            $query->where('elevation_gain_m', '<=', $max);
        }

        return $query;
    }

    public function scopeWithFeatures($query, array $features)
    {
        return $query->whereHas('features', fn ($q) => $q->whereIn('feature_type', $features));
    }

    public function getAvgRatingAttribute(): float
    {
        if (! is_null($this->attributes['avg_rating'] ?? null)) {
            return (float) $this->attributes['avg_rating'];
        }

        return (float) ($this->avgRatingModel?->avg_rating ?? 0);
    }

    public function getRatingCountAttribute(): int
    {
        return $this->avgRatingModel?->rating_count ?? 0;
    }

    /**
     * Return the route geometry as decoded GeoJSON.
     *
     * The PostGIS `geometry` column is stored as a LINESTRING for spatial
     * queries but is not read as GeoJSON by the connection. When a query
     * selects `ST_AsGeoJSON(geometry) as geometry` it is decoded directly;
     * otherwise the LineString is rebuilt from the stored `gpx_data`.
     */
    public function getGeometryAttribute(): ?array
    {
        $raw = $this->attributes['geometry'] ?? null;

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['type'])) {
                return $decoded;
            }
        } elseif (is_array($raw)) {
            return $raw;
        }

        $segments = $this->gpx_data['tracks'][0]['segments'] ?? [];
        $coordinates = [];

        foreach ($segments as $segment) {
            foreach ($segment as $point) {
                $coordinates[] = [$point[0], $point[1]];
            }
        }

        return $coordinates ? ['type' => 'LineString', 'coordinates' => $coordinates] : null;
    }

    public function getFormattedDurationAttribute(): string
    {
        $min = $this->estimated_time_min;
        if (! $min || $min < 0) {
            return '—';
        }
        if ($min < 60) {
            return $min.' min';
        }
        $h = intdiv($min, 60);
        $m = $min % 60;
        if ($m === 0) {
            return $h.'h';
        }

        return $h.'h '.$m.'m';
    }
}
