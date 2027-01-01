<?php

namespace App\Http\Controllers;

use App\Models\GroupRide;
use Carbon\Carbon;
use Illuminate\Support\Str;

class RideCalendarController extends Controller
{
    public function show(GroupRide $ride)
    {
        $this->authorize('view', $ride);
        abort_unless($ride->isAttendee(auth()->id()), 403);

        $ride->loadMissing(['route', 'routeOptions.route', 'meetingPoints', 'organizer']);

        $attendee = $ride->attendees()
            ->where('user_id', auth()->id())
            ->where('ride_version', $ride->version)
            ->where('status', 'confirmed')
            ->with('startMeetingPoint')
            ->first();

        $startPoint = $attendee?->startMeetingPoint;
        $timezone = $ride->timezoneName();

        $start = ($startPoint && $startPoint->meeting_time)
            ? $startPoint->timeOn($ride->ride_date, $timezone)->utc()
            : $ride->ride_date->copy()->utc();

        $minutes = $ride->leadingRoute()?->estimated_time_min
            ?? $ride->route?->estimated_time_min
            ?? 120;
        $minutes = max(30, (int) $minutes);
        $end = $start->copy()->addMinutes($minutes);

        $title = $ride->title ?? $ride->leadingRoute()?->name ?? $ride->route?->name ?? 'Ride';
        $locationName = $startPoint?->name ?: $ride->meeting_point_name;
        $locationLat = $startPoint?->lat ?? $ride->meeting_point_lat;
        $locationLng = $startPoint?->lng ?? $ride->meeting_point_lng;
        $mapUrl = $startPoint?->mapUrl() ?? $ride->meetingPointMapUrl();

        $location = $locationName ?? '';
        if ($location === '' && is_numeric($locationLat) && is_numeric($locationLng)) {
            $location = $locationLat.', '.$locationLng;
        }

        $descriptionParts = [];
        $descriptionParts[] = 'Ride: '.route('rides.show', $ride);

        $route = $ride->leadingRoute() ?? $ride->route;
        if ($route) {
            $descriptionParts[] = 'Route: '.$route->name;
            $descriptionParts[] = 'Route link: '.route('routes.show', $route);
        }

        if ($ride->organizer) {
            $ride->loadMissing('organizer');
            $descriptionParts[] = 'Organizer: '.$ride->organizer->name;
        }

        if ($locationName) {
            $descriptionParts[] = 'Meeting point: '.$locationName;
        }
        if ($mapUrl) {
            $descriptionParts[] = 'Map: '.$mapUrl;
        }
        if ($ride->description) {
            $descriptionParts[] = '';
            $descriptionParts[] = $ride->description;
        }

        $description = implode("\n", $descriptionParts);

        $uid = 'ride-'.$ride->id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'route-connect');
        $status = $ride->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED';

        $ics = $this->buildIcs([
            'uid' => $uid,
            'dtstamp' => now()->utc(),
            'dtstart' => $start,
            'dtend' => $end,
            'summary' => $title,
            'description' => $description,
            'location' => $location,
            'url' => route('rides.show', $ride),
            'status' => $status,
            'geo_lat' => $locationLat,
            'geo_lng' => $locationLng,
        ]);

        $filename = Str::slug($title) ?: 'ride';
        $filename .= '-'.$ride->id.'.ics';

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array{uid:string,dtstamp:Carbon,dtstart:Carbon,dtend:Carbon,summary:string,description:string,location:string,url:string,status:string,geo_lat:mixed,geo_lng:mixed}  $event
     */
    private function buildIcs(array $event): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Route Connect//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$this->escapeIcsText($event['uid']),
            'DTSTAMP:'.$event['dtstamp']->format('Ymd\THis\Z'),
            'DTSTART:'.$event['dtstart']->format('Ymd\THis\Z'),
            'DTEND:'.$event['dtend']->format('Ymd\THis\Z'),
            'SUMMARY:'.$this->escapeIcsText($event['summary']),
            'DESCRIPTION:'.$this->escapeIcsText($event['description']),
            'URL:'.$this->escapeIcsText($event['url']),
            'STATUS:'.$this->escapeIcsText($event['status']),
        ];

        if ($event['location'] !== '') {
            $lines[] = 'LOCATION:'.$this->escapeIcsText($event['location']);
        }

        if (is_numeric($event['geo_lat']) && is_numeric($event['geo_lng'])) {
            $lines[] = 'GEO:'.((float) $event['geo_lat']).';'.((float) $event['geo_lng']);
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    private function escapeIcsText(string $value): string
    {
        $value = str_replace('\\', '\\\\', $value);
        $value = str_replace(["\r\n", "\n", "\r"], '\\n', $value);
        $value = str_replace(';', '\\;', $value);
        $value = str_replace(',', '\\,', $value);

        return $value;
    }
}
