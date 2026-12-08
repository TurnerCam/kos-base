<?php

namespace App\Statistics;

/**
 * What one chart shows, in a form the page's chart script (public/js/kos-charts.js) draws with
 * Chart.js. Kept as plain data so a report's numbers can be tested without a browser.
 */
final class Chart
{
    /** @var array<string, mixed> */
    private array $spec;

    /**
     * @param  'line'|'bar'|'matrix'  $type
     * @param  list<string>  $labels
     */
    private function __construct(string $type, array $labels)
    {
        $this->spec = ['type' => $type, 'labels' => array_values(array_map('strval', $labels)), 'series' => []];
    }

    /** @param  list<string>  $labels */
    public static function line(array $labels): self
    {
        return new self('line', $labels);
    }

    /** @param  list<string>  $labels */
    public static function bar(array $labels): self
    {
        return new self('bar', $labels);
    }

    /**
     * A heat map: one row per label in $rows, one column per label in $columns.
     *
     * @param  list<string>  $rows
     * @param  list<string>  $columns
     * @param  list<list<int|float>>  $values  $values[row][column]
     */
    public static function heatmap(array $rows, array $columns, array $values, string $valueLabel): self
    {
        $chart = new self('matrix', $columns);
        $chart->spec['rows'] = array_values(array_map('strval', $rows));
        $chart->spec['values'] = array_map(fn ($row) => array_map(fn ($v) => (float) $v, array_values($row)), array_values($values));
        $chart->spec['valueLabel'] = $valueLabel;

        return $chart;
    }

    /**
     * Adds a data series. Colours are picked in order (blue, orange, aqua...) unless given.
     *
     * @param  list<int|float|null>  $values
     * @param  array{color?: string, faint?: bool, fill?: bool, pointColors?: list<string|null>}  $style  pointColors: a colour for each point (null: the series colour)
     */
    public function series(string $label, array $values, array $style = []): self
    {
        $this->spec['series'][] = ['label' => $label, 'data' => array_map(fn ($v) => $v === null ? null : $v + 0, array_values($values))] + $style;

        return $this;
    }

    public function title(string $title): self
    {
        $this->spec['title'] = $title;

        return $this;
    }

    public function stacked(): self
    {
        $this->spec['stacked'] = true;

        return $this;
    }

    /** Values are percentages: the axis and tooltips show a % sign. */
    public function percent(): self
    {
        $this->spec['percent'] = true;

        return $this;
    }

    public function axes(?string $x = null, ?string $y = null): self
    {
        $this->spec['xTitle'] = $x;
        $this->spec['yTitle'] = $y;

        return $this;
    }

    /**
     * Shows only the last $default points, with a slider to show from $min to $max of them,
     * $step at a time. Coloured points (a series' pointColors) are shown only while
     * $coloursUpTo points or fewer are on the chart.
     */
    public function window(int $min, int $max, int $step, int $default, string $unit, ?int $coloursUpTo = null): self
    {
        $this->spec['window'] = ['min' => $min, 'max' => $max, 'step' => $step, 'default' => $default, 'unit' => $unit, 'coloursUpTo' => $coloursUpTo];

        return $this;
    }

    public function height(int $pixels): self
    {
        $this->spec['height'] = $pixels;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->spec;
    }
}
