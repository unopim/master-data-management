@use('Webkul\MasterDataManagement\Quality\TrendChart')

<div class="mt-6 p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <p class="text-base text-gray-800 dark:text-white font-semibold">
            {{ trans('masterdata::app.quality-dashboard.index.trend', ['type' => $selected?->name ?: $selected?->code]) }}
        </p>

        <div class="flex flex-wrap gap-2">
            @foreach ($ranges as $option)
                <a
                    href="{{ route('admin.masterdata.quality_dashboard.index', ['entity_type' => $selected?->id, 'days' => $option->value]) }}"
                    class="{{ $option === $range ? 'primary-button' : 'secondary-button' }}"
                    data-no-ajax-nav
                    data-masterdata-days="{{ $option->value }}"
                    @if ($option === $range) aria-current="true" @endif
                >
                    {{ $option->label() }}
                </a>
            @endforeach
        </div>
    </div>

    @if ($chart->isEmpty())
        <x-admin::list.empty-state :title="trans('masterdata::app.quality-dashboard.index.trend-empty')" />
    @else
        @php
            [$from, $to] = $chart->span();
        @endphp

        <svg
            viewBox="0 0 {{ TrendChart::WIDTH }} {{ TrendChart::HEIGHT }}"
            class="w-full h-auto"
            role="img"
            aria-label="{{ trans('masterdata::app.quality-dashboard.index.chart-label', ['type' => $selected?->name ?: $selected?->code, 'from' => $from, 'to' => $to]) }}"
        >
            @foreach (TrendChart::GRID as $line)
                <line
                    x1="{{ TrendChart::PAD_LEFT }}"
                    x2="{{ TrendChart::WIDTH - TrendChart::PAD_RIGHT }}"
                    y1="{{ $chart->y($line) }}"
                    y2="{{ $chart->y($line) }}"
                    style="stroke: var(--chart-muted)"
                    stroke-opacity="0.4"
                    stroke-width="1"
                />

                <text
                    x="{{ TrendChart::PAD_LEFT - 8 }}"
                    y="{{ $chart->y($line) + 4 }}"
                    text-anchor="end"
                    font-size="11"
                    class="text-gray-500 dark:text-gray-400"
                    style="fill: currentColor"
                >{{ trans('masterdata::app.quality-dashboard.index.percent', ['value' => $line]) }}</text>
            @endforeach

            @foreach ($chart->series() as $series)
                @foreach ($series['segments'] as $segment)
                    <polyline
                        points="{{ $segment }}"
                        fill="none"
                        style="stroke: var({{ $series['metric']->chartToken() }})"
                        stroke-width="2"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                    />
                @endforeach

                @foreach ($series['points'] as $point)
                    <circle
                        cx="{{ $point['x'] }}"
                        cy="{{ $point['y'] }}"
                        r="3"
                        style="fill: var({{ $series['metric']->chartToken() }})"
                    >
                        <title>{{ $series['metric']->label() }} &middot; {{ $point['date'] }}: {{ trans('masterdata::app.quality-dashboard.index.percent', ['value' => number_format($point['value'], 1)]) }}</title>
                    </circle>
                @endforeach
            @endforeach
        </svg>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-2 text-xs text-gray-600 dark:text-gray-300">
            <span>{{ $from }}</span>

            <span class="flex flex-wrap gap-x-4 gap-y-1">
                @foreach ($chart->series() as $series)
                    <span class="flex items-center gap-1.5">
                        <span
                            class="inline-block w-3 h-3 rounded-sm"
                            style="background: var({{ $series['metric']->chartToken() }})"
                            aria-hidden="true"
                        ></span>

                        {{ $series['metric']->label() }}

                        @if ($series['latest'] !== null)
                            <span class="font-semibold">{{ trans('masterdata::app.quality-dashboard.index.percent', ['value' => number_format($series['latest'], 1)]) }}</span>
                        @endif
                    </span>
                @endforeach
            </span>

            <span>{{ $to }}</span>
        </div>
    @endif
</div>
