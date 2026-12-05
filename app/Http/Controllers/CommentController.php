<?php

namespace App\Http\Controllers;

use App\Events\CommentCreated;
use App\Models\Route;
use App\Models\RouteComment;
use App\Services\GroupPermissionService;
use App\Support\AppPermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    public function store(Request $request, Route $route)
    {
        $this->authorize('view', $route);

        try {
            $this->authorize('comment', $route);
        } catch (AuthorizationException $exception) {
            $group = $route->group;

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
            'parent_id' => 'nullable|exists:route_comments,id',
        ]);

        if ($request->filled('parent_id')) {
            $parent = RouteComment::find($request->parent_id);
            abort_unless($parent && $parent->route_id === $route->id, 422, 'Invalid parent comment.');
        }

        $comment = RouteComment::create([
            'route_id' => $route->id,
            'user_id' => Auth::id(),
            'parent_id' => $request->parent_id,
            'content' => $request->content,
        ]);

        $comment->load('user');

        $author = Auth::user();

        event(new CommentCreated($route, $comment, $author));

        return response()->json([
            'success' => true,
            'comment' => $comment,
        ]);
    }

    public function update(Request $request, RouteComment $comment)
    {
        $this->authorize('update', $comment);

        $request->validate([
            'content' => 'required|string|max:5000',
        ]);

        $comment->update([
            'content' => $request->content,
            'is_edited' => true,
        ]);

        return response()->json(['success' => true, 'comment' => $comment]);
    }

    public function destroy(RouteComment $comment)
    {
        $this->authorize('delete', $comment);
        $comment->delete();

        return response()->json(['success' => true]);
    }
}
