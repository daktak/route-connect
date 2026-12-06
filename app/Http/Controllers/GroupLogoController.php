<?php

namespace App\Http\Controllers;

use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GroupLogoController extends Controller
{
    public function update(Request $request, Group $group)
    {
        $this->authorize('updateLogo', $group);

        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $oldPath = $group->logo_path;
        $extension = strtolower($request->file('logo')->getClientOriginalExtension());
        $path = $request->file('logo')->storeAs(
            'group-logos/'.$group->id,
            Str::uuid().'.'.$extension,
            'public'
        );

        $group->update(['logo_path' => $path]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Group logo updated.');
    }

    public function destroy(Group $group)
    {
        $this->authorize('updateLogo', $group);

        $oldPath = $group->logo_path;
        $group->update(['logo_path' => null]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Group logo removed.');
    }
}
