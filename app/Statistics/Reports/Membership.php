<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Membership extends Report
{
    public function name(): string
    {
        return 'Membership';
    }

    public function question(): string
    {
        return 'How has the number of members changed, and how many joined and left each year?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Members at the end of each month: active or on hiatus. Joined counts first-time and returning members; '
            .'left counts anyone who stopped being a member. The last year is the year to date.';
    }

    public function charts(Period $period): array
    {
        $first = DB::table('user_statuses')->min('created_at');
        $rows = $this->rows('membership', $period, ['history_from' => $first ? CarbonImmutable::parse($first)->startOfMonth() : $period->monthStart()]);

        $years = [];
        foreach ($rows as $row) {
            $year = substr($row['month'], 0, 4);
            $years[$year]['joined'] = ($years[$year]['joined'] ?? 0) + (int) $row['joined'];
            $years[$year]['left'] = ($years[$year]['left'] ?? 0) + (int) $row['left'];
        }

        return [
            Chart::line(self::labels($rows, 'month'))->title('Members at the end of each month')
                ->series('Members', self::numbers($rows, 'members_at_month_end'), ['fill' => true]),
            Chart::bar(array_map('strval', array_keys($years)))->title('Joined and left each year')
                ->series('Joined', array_column($years, 'joined'))
                ->series('Left', array_column($years, 'left')),
        ];
    }
}
