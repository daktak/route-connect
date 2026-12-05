<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupNotificationSetting extends Model
{
    protected $fillable = ['group_id', 'event', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
