<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailDigestLog extends Model
{
    protected $fillable = ['user_id', 'period_start', 'period_end', 'notification_count', 'sent_at'];

    protected $casts = [
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
