<?php

namespace App\Http\Controllers;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Services\GroupPermissionService;
use App\Support\AppPermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RideCommentController extends Controller
{
    public function store(Request $request, GroupRide $ride)
    {
        $this->authorize('view', $ride);

        try {
            $this->authorize('create', [RideComment::class, $ride]);
        } catch (AuthorizationException $exception) {
            $group = $ride->group;

            if ($group && ! app(GroupPermissionService::class)->can(Auth::user(), AppPermissions::ALLOW_ROUTE_COMMENTS, $group)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Group has disabled comments.',
                ], 403);
            }

            throw $exception;
        }

        $request->validate([
            'content' => 'required|string|max:5000',
            'parent_id' => 'nullable|exists:ride_comments,id',
        ]);

        $comment = RideComment::create([
            'ride_id' => $ride->id,
            'user_id' => Auth::id(),
            'parent_id' => $request->parent_id,
            'content' => $request->content,
        ]);

        $comment->load('user');

        return response()->json([
            'success' => true,
            'comment' => $comment,
        ]);
    }

    public function update(Request $request, RideComment $rideComment)
    {
        $this->authorize('update', $rideComment);

        $request->validate([
            'content' => 'required|string|max:5000',
        ]);

        $rideComment->update([
            'content' => $request->content,
            'is_edited' => true,
        ]);

        return response()->json(['success' => true, 'comment' => $rideComment]);
    }

    public function destroy(RideComment $rideComment)
    {
        $this->authorize('delete', $rideComment);
        $rideComment->delete();

        return response()->json(['success' => true]);
    }
}
