<?php

namespace App\Console\Commands;

use App\Metrics\Builder;
use App\Statistics\Period;
use Illuminate\Console\Command;

/**
 * The same as "Wipe and recompute" on /dev/metrics, from the command line: for a server set up
 * by script, or after generating synthetic data. Not scheduled.
 */
class MetricsBuild extends Command
{
    protected $signature = 'metrics:build';

    protected $description = 'Wipe the metrics tables behind the Statistics pages and work them out again';

    public function handle(): int
    {
        $build = (new Builder)->run(new Period);
        $this->info('Wiped and worked out again: '.number_format($build->rows).' rows in '.$build->seconds.' seconds, figures before '.$build->as_of.'.');

        return self::SUCCESS;
    }
}
