/*
 * kOS charts: draws every <canvas data-kos-chart="..."> on the page with Chart.js 4. The data
 * attribute holds a chart described by App\Statistics\Chart (type, labels, series and options).
 * Heat maps use the chartjs-chart-matrix plugin. Loaded by the AdminLTE "Chartjs" plugin.
 */
(function () {
    'use strict';

    var COLORS = ['#2a78d6', '#eb6834', '#1baf7a', '#8a5ad6', '#d6a12a', '#0d366b'];
    var FAINT = '#b7d3f6';

    function withPercent(value) {
        return value + '%';
    }

    // Light to dark blue, for heat map cells: t from 0 to 1.
    function shade(t) {
        var light = [243, 247, 253], dark = [13, 54, 107];
        t = Math.max(0, Math.min(1, t));
        return 'rgb(' + light.map(function (v, i) { return Math.round(v + (dark[i] - v) * t); }).join(',') + ')';
    }

    function title(spec) {
        // A line break in the title starts a second line.
        return { display: !!spec.title, text: (spec.title || '').split('\n'), align: 'start', font: { weight: 'normal' } };
    }

    // Tooltip lines: a % sign for percentages, and with spec.total a "Total" line after the
    // series, in the same style.
    function tooltipCallbacks(spec) {
        var callbacks = {};
        if (spec.percent) {
            callbacks.label = function (c) { return c.dataset.label + ': ' + c.formattedValue + '%'; };
        }
        if (spec.total) {
            callbacks.afterBody = function (items) {
                var sum = items.reduce(function (total, item) { return total + (item.raw || 0); }, 0);
                return 'Total: ' + sum.toLocaleString();
            };
        }
        return callbacks;
    }

    function lineOrBar(spec) {
        var next = 0;
        var many = spec.labels.length > 100;
        var datasets = spec.series.map(function (s) {
            var color = s.color || (s.faint ? FAINT : COLORS[next++ % COLORS.length]);
            var set = { label: s.label, data: s.data, backgroundColor: color, borderColor: color };
            if (spec.type === 'line') {
                set.borderWidth = s.faint ? 1 : 2;
                set.pointRadius = many ? 0 : 3;
                set.tension = s.onlyAbove ? 0.4 : 0.2;
                set.fill = !!s.fill;
                if (s.fill) {
                    set.backgroundColor = color + '22';
                }
                if (s.pointColors) {
                    // Marked points: their own colour, and a little larger.
                    set.pointBackgroundColor = s.pointColors.map(function (c) { return c || color; });
                    set.pointBorderColor = set.pointBackgroundColor;
                    set.pointRadius = s.pointColors.map(function (c) { return c ? 5 : (many ? 0 : 3); });
                }
            }
            return set;
        });

        return {
            type: spec.type,
            data: { labels: spec.labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: datasets.length > 1 },
                    title: title(spec),
                    tooltip: { callbacks: tooltipCallbacks(spec) }
                },
                scales: {
                    // axisLabels: the axis's own labels, one per point ('' for none); the labels
                    // themselves are then only used in tooltips.
                    x: { stacked: !!spec.stacked, grid: { display: false },
                        ticks: spec.axisLabels
                            ? { maxRotation: 0, autoSkip: false, callback: function (value, i) { return spec.axisLabels[i]; } }
                            : { maxRotation: 0, autoSkip: true },
                        title: { display: !!spec.xTitle, text: spec.xTitle || '' } },
                    y: { stacked: !!spec.stacked, beginAtZero: true, ticks: spec.percent ? { callback: withPercent } : {},
                        title: { display: !!spec.yTitle, text: spec.yTitle || '' } }
                }
            }
        };
    }

    // A pie: one slice per label, coloured in order; tooltips give the share.
    function pie(spec) {
        var s = spec.series[0];
        return {
            type: 'pie',
            data: { labels: spec.labels, datasets: [{ label: s.label, data: s.data,
                backgroundColor: spec.labels.map(function (l, i) { return COLORS[i % COLORS.length]; }),
                borderColor: '#ffffff', borderWidth: 2 }] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    title: title(spec),
                    tooltip: { callbacks: { label: function (c) { return c.label + ': ' + c.formattedValue + (spec.percent ? '%' : ''); } } }
                }
            }
        };
    }

    function heatmap(spec) {
        var columns = spec.labels, rows = spec.rows, cells = [];
        // scaleMax: a colour scale shared with other choices (see App\Statistics\Chart::choices).
        var max = spec.scaleMax || 0;
        rows.forEach(function (row, i) {
            columns.forEach(function (column, j) {
                var v = spec.values[i][j];
                max = Math.max(max, v);
                cells.push({ x: column, y: row, v: v });
            });
        });

        return {
            type: 'matrix',
            data: {
                datasets: [{
                    label: spec.valueLabel,
                    data: cells,
                    backgroundColor: function (c) { return shade(max ? c.raw.v / max : 0); },
                    borderColor: '#ffffff',
                    borderWidth: 1,
                    width: function (c) { var a = c.chart.chartArea; return a ? a.width / columns.length - 1 : 0; },
                    height: function (c) { var a = c.chart.chartArea; return a ? a.height / rows.length - 1 : 0; }
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    title: title(spec),
                    tooltip: { callbacks: {
                        title: function () { return ''; },
                        label: function (c) { return c.raw.y + ' ' + c.raw.x + ': ' + c.raw.v + ' (' + spec.valueLabel + ')'; }
                    } }
                },
                scales: {
                    x: { type: 'category', labels: columns, offset: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                    // The matrix plugin reverses this axis by default; the first row goes at the top.
                    y: { type: 'category', labels: rows, offset: true, reverse: false, grid: { display: false } }
                }
            }
        };
    }

    // What a chart with a window (see App\Statistics\Chart::window) shows at slider value n: the last
    // n points, or, above the blocks threshold, enough whole blocks (such as weeks) to cover n,
    // rounding up. Returns the chart to draw and the slider's label.
    function windowed(spec, n) {
        var w = spec.window, blocks = w.blocks;
        if (blocks && n > blocks.above) {
            var count = Math.min(Math.ceil(n / blocks.size), blocks.labels.length);
            var start = blocks.labels.length - count;
            var years = blocks.years;
            return {
                label: years && count > years.above ? (count / years.perYear).toFixed(2) + ' years' : count + ' ' + blocks.unit,
                spec: Object.assign({}, spec, {
                    labels: blocks.labels.slice(start),
                    axisLabels: blocks.axisLabels ? thinned(blocks.axisLabels, start, count) : undefined,
                    series: blocks.series
                        .filter(function (s) { return !s.onlyAbove || count > s.onlyAbove; })
                        .map(function (s) { return Object.assign({}, s, { data: s.data.slice(start) }); })
                })
            };
        }
        var from = Math.max(0, spec.labels.length - n);
        return {
            label: n + ' ' + w.unit,
            spec: Object.assign({}, spec, {
                labels: spec.labels.slice(from),
                series: spec.series.map(function (s) {
                    var copy = Object.assign({}, s, { data: s.data.slice(from) });
                    copy.pointColors = s.pointColors ? s.pointColors.slice(from) : undefined;
                    return copy;
                })
            })
        };
    }

    // The axis labels for count blocks from start, with the year past axisLabels.yearAbove blocks,
    // keeping at most 12 so they never crowd (every second or third month on long charts).
    function thinned(axisLabels, start, count) {
        var labels = (count > axisLabels.yearAbove ? axisLabels.withYear : axisLabels.plain).slice(start, start + count);
        var shown = labels.filter(function (l) { return l !== ''; }).length;
        var every = Math.max(1, Math.ceil(shown / 12)), seen = 0;
        return labels.map(function (l) {
            if (l === '') {
                return '';
            }
            return (seen++ % every === 0) ? l : '';
        });
    }

    function draw(canvas, spec) {
        if (canvas.kosChart) {
            canvas.kosChart.destroy();
        }
        canvas.kosChart = new Chart(canvas, spec.type === 'matrix' ? heatmap(spec) : spec.type === 'pie' ? pie(spec) : lineOrBar(spec));
    }

    function drawAll() {
        document.querySelectorAll('canvas[data-kos-chart]').forEach(function (canvas) {
            if (canvas.kosChart) {
                return;
            }
            var spec = JSON.parse(canvas.getAttribute('data-kos-chart'));
            if (spec.choices) {
                // A drop-down picks which values the heat map shows.
                var select = canvas.closest('.kos-chart-block').querySelector('[data-kos-choice]');
                var pick = function () {
                    var chosen = spec.choices.options.filter(function (o) { return o.name === select.value; })[0];
                    draw(canvas, Object.assign({}, spec, { values: chosen.values }));
                };
                select.addEventListener('change', pick);
                pick();
                return;
            }
            if (!spec.window) {
                draw(canvas, spec);
                return;
            }
            var block = canvas.closest('.kos-chart-block');
            var slider = block.querySelector('[data-kos-window]');
            var label = block.querySelector('[data-kos-window-label]');
            // While the slider is dragged only its label follows; the chart is redrawn once it is
            // let go ("change" fires on release, and on each arrow key press).
            slider.addEventListener('input', function () {
                label.textContent = windowed(spec, parseInt(slider.value, 10)).label;
            });
            var show = function () {
                var shown = windowed(spec, parseInt(slider.value, 10));
                label.textContent = shown.label;
                draw(canvas, shown.spec);
            };
            slider.addEventListener('change', show);
            show();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', drawAll);
    } else {
        drawAll();
    }
})();
