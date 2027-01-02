<?php

namespace App\Services;

use App\Models\GroupRide;
use App\Services\Concerns\HandlesOpenMeteoData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WeatherService
{
    use HandlesOpenMeteoData;

    private const HOURLY = [
        'temperature_2m',
        'apparent_temperature',
        'precipitation_probability',
        'weather_code',
        'wind_speed_10m',
        'wind_gusts_10m',
        'uv_index',
    ];

    private const DAILY = [
        'sunrise',
        'sunset',
    ];

    /**
     * Resolve a forecast for each ride, batched into a single API request.
     *
     * @param  Collection<int, GroupRide>  $rides
     * @return array<int, array<string, mixed>|null>
     */
    public function forRides(Collection $rides): array
    {
        $coordsByRide = [];
        $locations = [];

        foreach ($rides as $ride) {
            $coords = $this->resolveCoordinates($ride);
            $coordsByRide[$ride->id] = $coords;

            if ($coords) {
                $locations[$this->cacheKey($coords['lat'], $coords['lng'])] = $coords;
            }
        }

        $forecasts = $this->fetchLocations($locations);

        $result = [];
        foreach ($rides as $ride) {
            $coords = $coordsByRide[$ride->id] ?? null;
            $forecast = $coords
                ? ($forecasts[$this->cacheKey($coords['lat'], $coords['lng'])] ?? null)
                : null;

            $result[$ride->id] = $forecast ? $this->forecastForRide($ride, $forecast) : null;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forRide(GroupRide $ride): ?array
    {
        $coords = $this->resolveCoordinates($ride);
        if (! $coords) {
            return null;
        }

        $key = $this->cacheKey($coords['lat'], $coords['lng']);
        $forecasts = $this->fetchLocations([$key => $coords]);
        $forecast = $forecasts[$key] ?? null;

        return $forecast ? $this->forecastForRide($ride, $forecast) : null;
    }

    /**
     * @param  array<int, array{lat: float, lng: float}>  $locations
     * @return array<string, array<string, array<int, mixed>>>
     */
    private function fetchLocations(array $locations): array
    {
        if (empty($locations)) {
            return [];
        }

        $result = [];
        $misses = [];

        foreach ($locations as $key => $coords) {
            if ($this->isFailureCached($key)) {
                continue;
            }

            $cached = Cache::get($key);
            if ($cached !== null) {
                $result[$key] = $cached;
            } else {
                $misses[$key] = $coords;
            }
        }

        if (empty($misses)) {
            return $result;
        }

        $lats = [];
        $lngs = [];
        foreach ($misses as $coords) {
            $lats[] = round($coords['lat'], 4);
            $lngs[] = round($coords['lng'], 4);
        }

        try {
            $response = Http::timeout((int) config('services.open_meteo.timeout', 5))
                ->retry((int) config('services.open_meteo.retry_attempts', 1), 200)
                ->get(
                    config('services.open_meteo.base_url'),
                    [
                        'latitude' => implode(',', $lats),
                        'longitude' => implode(',', $lngs),
                        'hourly' => implode(',', self::HOURLY),
                        'daily' => implode(',', self::DAILY),
                        'timezone' => 'auto',
                        'timeformat' => 'unixtime',
                        'forecast_days' => config('services.open_meteo.forecast_days', 16),
                    ]
                );
        } catch (\Throwable $e) {
            Log::warning('Open-Meteo request failed', ['message' => $e->getMessage()]);
            foreach (array_keys($misses) as $key) {
                $this->cacheFailure($key);
            }

            return $result;
        }

        if (! $response->successful()) {
            Log::warning('Open-Meteo returned an error', ['status' => $response->status()]);
            foreach (array_keys($misses) as $key) {
                $this->cacheFailure($key);
            }

            return $result;
        }

        $data = $response->json();
        $entries = array_is_list($data) ? $data : [$data];

        $index = 0;
        foreach ($misses as $key => $coords) {
            $entry = $entries[$index] ?? null;
            $index++;

            if (! is_array($entry) || empty($entry['hourly']['time'])) {
                $this->cacheFailure($key);

                continue;
            }

            $cached = [
                'hourly' => $entry['hourly'],
                'daily' => $entry['daily'] ?? [],
            ];
            Cache::put($key, $cached, config('services.open_meteo.cache_ttl', 1800));
            $result[$key] = $cached;
        }

        return $result;
    }

    /**
     * @param  array{hourly: array<string, array<int, mixed>>, daily: array<string, array<int, string>>}  $data
     * @return array<string, mixed>|null
     */
    private function forecastForRide(GroupRide $ride, array $data): ?array
    {
        $hourly = $data['hourly'] ?? [];
        $daily = $data['daily'] ?? [];

        $times = $hourly['time'] ?? [];
        if (empty($times)) {
            return null;
        }

        $target = $ride->ride_date->getTimestamp();
        $index = $this->closestIndex($times, $target);

        if ($index === null || abs((int) $times[$index] - $target) > 5400) {
            return null;
        }

        $code = (int) ($hourly['weather_code'][$index] ?? 0);

        $uv = $this->peakUvDuringRide($ride, $hourly, $times, $index, $target);
        $temperatureMax = $this->peakTemperatureDuringRide($ride, $hourly, $times, $target);

        // Extract sunrise/sunset for the ride date from daily data
        $sunrise = null;
        $sunset = null;
        $dailyTimes = $daily['time'] ?? [];
        if (! empty($dailyTimes)) {
            $rideTimestamp = $ride->ride_date->copy()->timezone($ride->timezoneName())->startOfDay()->getTimestamp();
            $dayIndex = $this->closestIndex($dailyTimes, $rideTimestamp);
            if ($dayIndex !== null && isset($daily['sunrise'][$dayIndex], $daily['sunset'][$dayIndex])) {
                $sunrise = Carbon::createFromTimestamp((int) $daily['sunrise'][$dayIndex], 'UTC');
                $sunset = Carbon::createFromTimestamp((int) $daily['sunset'][$dayIndex], 'UTC');
            }
        }

        return [
            'temperature' => $this->round($hourly['temperature_2m'][$index] ?? null),
            'temperature_max' => $temperatureMax,
            'apparent' => $this->round($hourly['apparent_temperature'][$index] ?? null),
            'precip_probability' => $this->round($hourly['precipitation_probability'][$index] ?? null),
            'wind_speed' => $this->round($hourly['wind_speed_10m'][$index] ?? null),
            'wind_gusts' => $this->round($hourly['wind_gusts_10m'][$index] ?? null),
            'weather_code' => $code,
            'condition' => $this->conditionLabel($code),
            'icon' => $this->conditionIcon($code),
            'uv_index' => $uv,
            'uv_level' => $uv === null ? null : $this->uvLabel($uv),
            'time' => Carbon::createFromTimestamp((int) $times[$index], 'UTC'),
            'sunrise' => $sunrise,
            'sunset' => $sunset,
        ];
    }

    /**
     * The highest UV index expected while the ride is underway, taken across
     * the hours the ride spans. Falls back to the value at the start hour when
     * the route has no estimated duration.
     *
     * @param  array{uv_index?: array<int, mixed>}  $hourly
     * @param  array<int, int|string>  $times
     */
    private function peakUvDuringRide(GroupRide $ride, array $hourly, array $times, int $index, int $target): ?float
    {
        $duration = (int) ($ride->route?->estimated_time_min ?? 0);

        if ($duration <= 0) {
            return $this->round($hourly['uv_index'][$index] ?? null);
        }

        return $this->peakDuringRide($hourly['uv_index'] ?? [], $times, $target, $duration)
            ?? $this->round($hourly['uv_index'][$index] ?? null);
    }

    /**
     * The highest temperature expected while the ride is underway. Unlike UV,
     * there is no start-hour fallback: without an estimated duration the
     * result is null and nothing extra is shown.
     *
     * @param  array{temperature_2m?: array<int, mixed>}  $hourly
     * @param  array<int, int|string>  $times
     */
    private function peakTemperatureDuringRide(GroupRide $ride, array $hourly, array $times, int $target): ?float
    {
        $duration = (int) ($ride->route?->estimated_time_min ?? 0);

        if ($duration <= 0) {
            return null;
        }

        return $this->peakDuringRide($hourly['temperature_2m'] ?? [], $times, $target, $duration);
    }

    /**
     * @param  array<int, mixed>  $series
     * @param  array<int, int|string>  $times
     */
    private function peakDuringRide(array $series, array $times, int $target, int $duration): ?float
    {
        if ($duration <= 0) {
            return null;
        }

        $windowStart = $target - ($target % 3600);
        $windowEnd = $target + ($duration * 60);

        $peak = null;
        foreach ($times as $i => $time) {
            $time = (int) $time;
            if ($time < $windowStart || $time >= $windowEnd) {
                continue;
            }

            $value = $series[$i] ?? null;
            if ($value === null) {
                continue;
            }

            $peak = $peak === null ? (float) $value : max($peak, (float) $value);
        }

        return $peak === null ? null : round($peak, 1);
    }

    private function cacheKey(float $lat, float $lng): string
    {
        return 'weather:'.round($lat, 3).':'.round($lng, 3).':'.now('UTC')->format('Y-m-d-H');
    }

    private function uvLabel(float $uv): string
    {
        return match (true) {
            $uv < 3 => 'Low',
            $uv < 6 => 'Moderate',
            $uv < 8 => 'High',
            $uv < 11 => 'Very high',
            default => 'Extreme',
        };
    }

    private function conditionLabel(int $code): string
    {
        return match (true) {
            $code === 0 => 'Clear sky',
            $code === 1 => 'Mainly clear',
            $code === 2 => 'Partly cloudy',
            $code === 3 => 'Overcast',
            in_array($code, [45, 48], true) => 'Fog',
            in_array($code, [51, 53, 55, 56, 57], true) => 'Drizzle',
            in_array($code, [61, 63, 65, 66, 67], true) => 'Rain',
            in_array($code, [71, 73, 75, 77], true) => 'Snow',
            in_array($code, [80, 81, 82], true) => 'Rain showers',
            in_array($code, [85, 86], true) => 'Snow showers',
            in_array($code, [95], true) => 'Thunderstorm',
            in_array($code, [96, 99], true) => 'Thunderstorm with hail',
            default => 'Unsettled',
        };
    }

    private function conditionIcon(int $code): string
    {
        return match (true) {
            $code === 0 => '☀️',
            in_array($code, [1, 2], true) => '🌤️',
            $code === 3 => '☁️',
            in_array($code, [45, 48], true) => '🌫️',
            in_array($code, [51, 53, 55, 56, 57], true) => '🌦️',
            in_array($code, [61, 63, 65, 66, 67], true) => '🌧️',
            in_array($code, [71, 73, 75, 77], true) => '❄️',
            in_array($code, [80, 81, 82], true) => '🌧️',
            in_array($code, [85, 86], true) => '🌨️',
            in_array($code, [95, 96, 99], true) => '⛈️',
            default => '🌡️',
        };
    }
}
