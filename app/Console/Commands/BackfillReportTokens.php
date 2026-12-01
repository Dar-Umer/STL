<?php

namespace App\Console\Commands;

use App\Models\SoilSample;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BackfillReportTokens extends Command
{
    protected $signature = 'backfill:report-tokens';
    protected $description = 'Generate report tokens for existing samples without one';

    public function handle()
    {
        $count = 0;
        SoilSample::whereNull('report_token')->chunkById(200, function ($samples) use (&$count) {
            foreach ($samples as $sample) {
                $token = Str::random(32);
                while (SoilSample::where('report_token', $token)->exists()) {
                    $token = Str::random(32);
                }
                $sample->report_token = $token;
                $sample->save();
                $count++;
            }
        });
        $this->info("Backfilled {$count} samples.");
    }
}
