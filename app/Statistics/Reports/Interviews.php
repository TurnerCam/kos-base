<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Interviews extends Report
{
    public function name(): string
    {
        return 'Interviews';
    }

    public function question(): string
    {
        return 'How many membership interviews happened each month?';
    }

    public function group(): string
    {
        return 'Joining';
    }

    public function about(): string
    {
        return 'An interview is one submitted membership application, counted on the day it happened (Toronto time). Complete months only.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('interviews', $period, ['apps_from' => self::firstApplicationMonth($period)]);

        return [Chart::bar(self::labels($rows, 'month'))->series('Interviews', self::numbers($rows, 'interviews'))];
    }

    /** The first month with an application (or the last complete month when there are none). */
    public static function firstApplicationMonth(Period $period): CarbonImmutable
    {
        $first = DB::table('form_submissions')->where('special_form', 'new_user_app')->min('created_at');

        return $first ? CarbonImmutable::parse($first)->startOfMonth() : $period->monthStart();
    }
}
