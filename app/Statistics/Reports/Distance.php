<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Distance extends Report
{
    public function name(): string
    {
        return 'Distance';
    }

    public function question(): string
    {
        return 'How far from the lab do members live?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Each member is placed at the centre of their postal area and measured in a straight line from the lab. Rings far out with few members are folded into one. Members whose postal code is missing or not recognised are left out.';
    }

    public function credits(): ?string
    {
        return 'Postal area locations: GeoNames (geonames.org), licensed under CC BY 4.0.';
    }

    public function charts(Period $period): array
    {
        $rows = array_values(array_filter($this->rows('distance', $period), fn ($r) => $r['ring'] !== null));

        return [Chart::bar(self::labels($rows, 'distance_from_lab'))->axes('Straight-line distance from the lab')
            ->series('Members', self::numbers($rows, 'members'))];
    }
}
