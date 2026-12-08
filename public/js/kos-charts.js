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
        return { display: !!spec.title, text: spec.title || '', align: 'start', font: { weight: 'normal' } };
    }

    function lineOrBar(spec) {
        var next = 0;
        var many = spec.labels.length > 40;
        var datasets = spec.series.map(function (s) {
            var color = s.color || (s.faint ? FAINT : COLORS[next++ % COLORS.length]);
            var set = { label: s.label, data: s.data, backgroundColor: color, borderColor: color };
            if (spec.type === 'line') {
                set.borderWidth = s.faint ? 1 : 2;
                set.pointRadius = many ? 0 : 3;
                set.tension = 0.2;
                set.fill = !!s.fill;
                if (s.fill) {
                    set.backgroundColor = color + '22';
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
                    tooltip: spec.percent ? { callbacks: { label: function (c) { return c.dataset.label + ': ' + c.formattedValue + '%'; } } } : {}
                },
                scales: {
                    x: { stacked: !!spec.stacked, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true },
                        title: { display: !!spec.xTitle, text: spec.xTitle || '' } },
                    y: { stacked: !!spec.stacked, beginAtZero: true, ticks: spec.percent ? { callback: withPercent } : {},
                        title: { display: !!spec.yTitle, text: spec.yTitle || '' } }
                }
            }
        };
    }

    function heatmap(spec) {
        var columns = spec.labels, rows = spec.rows, cells = [];
        var max = 0;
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

    function drawAll() {
        document.querySelectorAll('canvas[data-kos-chart]').forEach(function (canvas) {
            if (canvas.kosChart) {
                return;
            }
            var spec = JSON.parse(canvas.getAttribute('data-kos-chart'));
            canvas.kosChart = new Chart(canvas, spec.type === 'matrix' ? heatmap(spec) : lineOrBar(spec));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', drawAll);
    } else {
        drawAll();
    }
})();
