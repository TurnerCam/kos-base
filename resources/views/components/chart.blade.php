{{-- One chart, drawn in the browser by public/js/kos-charts.js. $chart is App\Statistics\Chart::toArray(). --}}
@props(['chart'])
<div class="kos-chart" style="position: relative; height: {{ $chart['height'] ?? ($chart['type'] === 'matrix' ? 260 : 320) }}px;">
    <canvas data-kos-chart="{{ json_encode($chart) }}" role="img" aria-label="{{ $chart['title'] ?? 'Chart' }}"></canvas>
</div>
