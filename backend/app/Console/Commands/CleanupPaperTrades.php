<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PaperTrade;
use Carbon\Carbon;

class CleanupPaperTrades extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cleanup:paper-trades {--days=7 : The number of days to retain logs}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Deletes old paper trade history logs to prevent database bloat';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $days = $this->option('days');
        $date = Carbon::now()->subDays($days);

        $this->info("Cleaning up paper trades older than {$days} days ({$date->toDateString()})...");

        // Delete trades older than the specified date
        $deletedCount = PaperTrade::where('created_at', '<', $date)->delete();

        $this->info("Successfully deleted {$deletedCount} old paper trade records.");
    }
}
