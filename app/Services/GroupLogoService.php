<?php

namespace App\Services;

use App\Models\Group;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GroupLogoService
{
    public function update(Group $group, UploadedFile $file): void
    {
        $oldPath = $group->logo_path;
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs(
            'group-logos/'.$group->id,
            Str::uuid().'.'.$extension,
            'public'
        );

        $group->update(['logo_path' => $path]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }
    }

    public function remove(Group $group): void
    {
        $oldPath = $group->logo_path;
        $group->update(['logo_path' => null]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }
    }
}
