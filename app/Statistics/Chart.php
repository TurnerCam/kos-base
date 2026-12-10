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
     * @param  'line'|'bar'|'matrix'|'pie'  $type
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
     * A pie: one slice per label, from one series. Slices take the colours in order, so two pies
     * with the same labels match.
     *
     * @param  list<string>  $labels
     */
    public static function pie(array $labels): self
    {
        return new self('pie', $labels);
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

    /** A line break ("\n") starts a second line. */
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

    /** Hovering over a point also shows the total of all series there ("Total: 40"). */
    public function withTotal(): self
    {
        $this->spec['total'] = true;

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
     * $step at a time ($unit names what one point is, such as "days").
     */
    public function window(int $min, int $max, int $step, int $default, string $unit): self
    {
        $this->spec['window'] = ['min' => $min, 'max' => $max, 'step' => $step, 'default' => $default, 'unit' => $unit];

        return $this;
    }

    /**
     * For a chart with a window: when the slider goes above $above, show these points instead,
     * each covering $size of the window's units (7 days: a week). A slider stop shows enough
     * whole blocks to cover it, rounding up. Point colours are not shown in blocks.
     *
     * $labels name each block in tooltips. $axisLabels, if given, are the axis's own labels: a
     * label (such as a month) on the first block it covers and '' on the rest, without and with the
     * year; the year is used when more than $axisLabels['yearAbove'] blocks are shown. Fewer axis
     * labels are drawn when there are too many to fit.
     *
     * @param  list<string>  $labels
     * @param  list<array{label: string, data: list<int|float|null>, fill?: bool, onlyAbove?: int}>  $series  onlyAbove: drawn only when more blocks than this are shown
     * @param  array{plain: list<string>, withYear: list<string>, yearAbove: int}|null  $axisLabels
     */
    public function inBlocksAbove(int $above, int $size, string $unit, array $labels, array $series, ?array $axisLabels = null): self
    {
        $this->spec['window']['blocks'] = ['above' => $above, 'size' => $size, 'unit' => $unit, 'labels' => array_values($labels), 'series' => $series, 'axisLabels' => $axisLabels];

        return $this;
    }

    /**
     * For a chart with blocks: above $above blocks, the slider's label counts years instead,
     * $perYear blocks to a year, to two decimal places ("Last 1.44 years").
     */
    public function blocksInYearsAbove(int $above, int $perYear): self
    {
        $this->spec['window']['blocks']['years'] = ['above' => $above, 'perYear' => $perYear];

        return $this;
    }

    /**
     * The x axis's own labels, one per point ('' for none), such as the year on the first week
     * of each year. The chart's labels are then shown only in tooltips.
     *
     * @param  list<string>  $labels
     */
    public function axisLabels(array $labels): self
    {
        $this->spec['axisLabels'] = array_values(array_map('strval', $labels));

        return $this;
    }

    /**
     * For a heat map: a drop-down named $label to show other values instead. $options maps each
     * choice's name to its values ($values[row][column]); $default is the one shown first. All
     * choices share one colour scale, so they compare.
     *
     * @param  array<string, list<list<int|float>>>  $options
     */
    public function choices(string $label, array $options, string $default): self
    {
        $this->spec['choices'] = [
            'label' => $label,
            'default' => $default,
            'options' => array_map(fn ($name, $values) => [
                'name' => (string) $name,
                'values' => array_map(fn ($row) => array_map(fn ($v) => (float) $v, array_values($row)), array_values($values)),
            ], array_keys($options), array_values($options)),
        ];
        $this->spec['scaleMax'] = (float) max(0, ...array_map(fn ($values) => max(0, ...array_map(fn ($row) => max(0, ...$row), $values)), array_values($options)));

        return $this;
    }

    /** Takes half the page's width on wide screens, so two charts sit side by side. */
    public function half(): self
    {
        $this->spec['half'] = true;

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
