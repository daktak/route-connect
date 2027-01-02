<?php

namespace App\Http\Controllers;

use App\Events\RideJoined;
use App\Events\RideLeft;
use App\Models\GroupRide;
use App\Models\RideAttendee;
use App\Models\RideRouteVote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RideAttendeeController extends Controller
{
    public function join(Request $request, GroupRide $ride)
    {
        $this->authorize('join', $ride);

        $request->validate([
            'start_meeting_point_id' => 'nullable|integer',
        ]);

        $startMeetingPointId = $this->resolveStartMeetingPointId($request, $ride);
        $ride->load('attendees');

        // Check if ride is full
        if ($ride->max_participants && $ride->confirmedAttendees()->where('ride_version', $ride->version)->count() >= $ride->max_participants) {
            return response()->json([
                'success' => false,
                'message' => 'This ride is full.',
            ], 422);
        }

        // Check if already attending current version
        $existing = $ride->attendees()
            ->where('user_id', Auth::id())
            ->where('ride_version', $ride->version)
            ->first();

        if ($existing) {
            if ($request->has('start_meeting_point_id')) {
                $existing->update(['start_meeting_point_id' => $startMeetingPointId]);

                return response()->json([
                    'success' => true,
                    'status' => $existing->status,
                    'start_meeting_point_id' => $existing->start_meeting_point_id,
                    'ride_version' => $ride->version,
                ]);
            }

            // Toggle status
            $statuses = ['confirmed', 'tentative', 'declined'];
            $currentIndex = array_search($existing->status, $statuses);
            $nextStatus = $statuses[($currentIndex + 1) % count($statuses)];

            $existing->update(['status' => $nextStatus]);

            // A vote only stands while the attendee is confirmed.
            if ($nextStatus !== 'confirmed') {
                RideRouteVote::where('group_ride_id', $ride->id)
                    ->where('user_id', Auth::id())
                    ->where('ride_version', $ride->version)
                    ->delete();
            }

            return response()->json([
                'success' => true,
                'status' => $nextStatus,
                'start_meeting_point_id' => $existing->start_meeting_point_id,
                'ride_version' => $ride->version,
            ]);
        }

        // Join for first time
        $attendee = RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => Auth::id(),
            'ride_version' => $ride->version,
            'status' => 'confirmed',
            'start_meeting_point_id' => $startMeetingPointId,
        ]);

        // Notify organizer + Discord
        event(new RideJoined($ride, Auth::user()));

        return response()->json([
            'success' => true,
            'status' => 'confirmed',
            'start_meeting_point_id' => $attendee->start_meeting_point_id,
            'ride_version' => $ride->version,
        ]);
    }

    public function leave(Request $request, GroupRide $ride)
    {
        $this->authorize('leave', $ride);

        $attendee = $ride->attendees()
            ->where('user_id', Auth::id())
            ->where('ride_version', $ride->version)
            ->first();

        if (! $attendee) {
            return response()->json([
                'success' => false,
                'message' => 'You are not attending this ride.',
            ], 422);
        }

        $attendee->delete();

        RideRouteVote::where('group_ride_id', $ride->id)
            ->where('user_id', Auth::id())
            ->where('ride_version', $ride->version)
            ->delete();

        event(new RideLeft($ride, Auth::user()));

        return response()->json(['success' => true]);
    }

    public function status(Request $request, GroupRide $ride)
    {
        $attendee = $ride->attendees()
            ->where('user_id', Auth::id())
            ->where('ride_version', $ride->version)
            ->first();

        return response()->json([
            'status' => $attendee?->status,
            'start_meeting_point_id' => $attendee?->start_meeting_point_id,
            'ride_version' => $ride->version,
        ]);
    }

    public function updateStartMeetingPoint(Request $request, GroupRide $ride)
    {
        if ($ride->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'Attendance cannot be changed for a completed or cancelled ride.',
            ], 422);
        }

        $request->validate([
            'start_meeting_point_id' => 'nullable|integer',
        ]);

        $startMeetingPointId = $this->resolveStartMeetingPointId($request, $ride);

        $attendee = $ride->attendees()
            ->where('user_id', Auth::id())
            ->where('ride_version', $ride->version)
            ->first();

        if (! $attendee) {
            return response()->json([
                'success' => false,
                'message' => 'You are not attending this ride.',
            ], 422);
        }

        if ($attendee->status !== 'confirmed') {
            return response()->json([
                'success' => false,
                'message' => 'Only confirmed attendees can choose a starting meeting point.',
            ], 422);
        }

        $attendee->update(['start_meeting_point_id' => $startMeetingPointId]);

        return response()->json([
            'success' => true,
            'start_meeting_point_id' => $attendee->start_meeting_point_id,
        ]);
    }

    private function resolveStartMeetingPointId(Request $request, GroupRide $ride): ?int
    {
        $value = $request->input('start_meeting_point_id');

        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        $id = (int) $value;

        if (! $ride->meetingPoints()->whereKey($id)->exists()) {
            abort(response()->json([
                'success' => false,
                'message' => 'Invalid starting meeting point.',
            ], 422));
        }

        return $id;
    }
}
