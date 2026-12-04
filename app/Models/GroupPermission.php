<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupPermission extends Model
{
    protected $fillable = ['group_id', 'permission_id', 'allowed'];

    protected $casts = ['allowed' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
