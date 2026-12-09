<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

final class LaserUse extends Report
{
    public function name(): string
    {
        return 'Laser use';
    }

    public function question(): string
    {
        return 'How many sessions are there on the Laser Cutter each week?';
    }

    public function group(): string
    {
        return 'Tools';
    }

    public function about(): string
    {
        return 'A session is a successful check at the Laser Cutter; taps by the same key fob within a minute are one session. kOS does not record how long a session lasts. Complete weeks only.';
    }

    public function charts(Period $period): array
    {
        $weeks = Metrics::series('laser_sessions', CarbonImmutable::parse('2000-01-01'), $period->weekEnd()->addDay());
        $sessions = array_map('intval', array_values($weeks));

        return [Chart::line(array_keys($weeks))
            ->series('Each week', $sessions, ['faint' => true])
            ->series('13-week average', self::movingAverage($sessions))];
    }
}
