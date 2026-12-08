<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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
        $laser = (int) DB::table('gatekeepers')->where('name', 'Laser Cutter')->value('id');
        $first = DB::table('authentications')->where('gatekeeper_id', $laser)->where('result', 'allow')->min('created_at');
        $from = $first ? CarbonImmutable::parse($first)->startOfWeek(CarbonImmutable::MONDAY) : $period->weekStart();
        $rows = $this->rows('laser-use', $period, ['laser' => $laser, 'laser_from' => $from]);
        $sessions = self::numbers($rows, 'sessions');

        return [Chart::line(self::labels($rows, 'week_start'))
            ->series('Each week', $sessions, ['faint' => true])
            ->series('13-week average', self::movingAverage($sessions))];
    }
}
