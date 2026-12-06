<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Services\GroupLogoService;
use Illuminate\Http\Request;

class GroupLogoController extends Controller
{
    public function update(Request $request, Group $group, GroupLogoService $logos)
    {
        $this->authorize('updateLogo', $group);

        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $logos->update($group, $request->file('logo'));

        return back()->with('success', 'Group logo updated.');
    }

    public function destroy(Group $group, GroupLogoService $logos)
    {
        $this->authorize('updateLogo', $group);

        $logos->remove($group);

        return back()->with('success', 'Group logo removed.');
    }
}
