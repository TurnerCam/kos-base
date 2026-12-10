{{-- One chart, drawn in the browser by public/js/kos-charts.js. $chart is App\Statistics\Chart::toArray(). --}}
@props(['chart'])
<div class="kos-chart-block">
    @isset($chart['window'])
        @php($window = $chart['window'])
        <div class="d-flex align-items-center mb-2">
            {{-- A fixed width, so the slider stays put under the mouse when the label's length changes. --}}
            <label class="mb-0 mr-3 text-nowrap" style="width: 11rem; flex-shrink: 0;" for="{{ $id = 'kos-window-'.uniqid() }}">Last <span data-kos-window-label>{{ $window['default'] }} {{ $window['unit'] }}</span></label>
            <input type="range" class="custom-range" style="max-width: 320px;" id="{{ $id }}" data-kos-window
                min="{{ $window['min'] }}" max="{{ $window['max'] }}" step="{{ $window['step'] }}" value="{{ $window['default'] }}">
        </div>
    @endisset
    @isset($chart['choices'])
        @php($choices = $chart['choices'])
        <div class="d-flex align-items-center mb-2">
            <label class="mb-0 mr-3 text-nowrap" for="{{ $id = 'kos-choice-'.uniqid() }}">{{ $choices['label'] }}</label>
            <select class="custom-select" style="max-width: 12rem;" id="{{ $id }}" data-kos-choice>
                @foreach($choices['options'] as $option)
                    <option value="{{ $option['name'] }}" @selected($option['name'] === $choices['default'])>{{ $option['name'] }}</option>
                @endforeach
            </select>
        </div>
    @endisset
    <div class="kos-chart" style="position: relative; height: {{ $chart['height'] ?? ($chart['type'] === 'matrix' ? 260 : 320) }}px;">
        <canvas data-kos-chart="{{ json_encode($chart) }}" role="img" aria-label="{{ $chart['title'] ?? 'Chart' }}"></canvas>
    </div>
</div>
