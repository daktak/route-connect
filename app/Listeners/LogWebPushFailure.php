<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use NotificationChannels\WebPush\Events\NotificationFailed;

class LogWebPushFailure
{
    public function handle(NotificationFailed $event): void
    {
        $report = $event->report;

        Log::warning('Web push delivery failed', [
            'endpoint' => $report->getEndpoint(),
            'status_code' => $report->getResponse()?->getStatusCode(),
            'reason' => $report->getReason(),
            'response' => $report->getResponseContent(),
        ]);
    }
}
