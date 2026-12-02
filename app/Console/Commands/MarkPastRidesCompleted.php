<?php

namespace App\Console\Commands;

use App\Models\GroupRide;
use Illuminate\Console\Command;

class MarkPastRidesCompleted extends Command
{
    protected $signature = 'rides:mark-past-completed {--dry-run : Report how many rides would be completed without updating}';

    protected $description = 'Mark past planned/confirmed group rides as completed once start time + estimated duration has passed';

    public function handle(): int
    {
        $now = now();

        $rides = GroupRide::query()
            ->whereIn('status', ['planned', 'confirmed'])
            ->where('ride_date', '<=', $now)
            ->with(['route', 'routeOptions.route'])
            ->get();

        $ids = $rides
            ->filter(fn (GroupRide $ride) => $ride->ride_date->copy()
                ->addMinutes(max(0, (int) ($ride->leadingRoute()?->estimated_time_min ?? 0)))
                ->lessThanOrEqualTo($now))
            ->modelKeys();

        $count = count($ids);

        if ($this->option('dry-run')) {
            $this->info("Would mark {$count} ride(s) as completed.");

            return self::SUCCESS;
        }

        if ($count > 0) {
            GroupRide::query()
                ->whereIn('id', $ids)
                ->whereIn('status', ['planned', 'confirmed'])
                ->update(['status' => 'completed']);
        }

        $this->info("Marked {$count} ride(s) as completed.");

        return self::SUCCESS;
    }
}
