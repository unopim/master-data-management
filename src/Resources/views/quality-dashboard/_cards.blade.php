@use('Webkul\MasterDataManagement\Enums\QualityMetric')

@foreach ($types as $type)
    @php
        $latest = $scorecards[$type->id]['latest'] ?? null;
        $previous = $scorecards[$type->id]['previous'] ?? null;
    @endphp

    <x-admin::card
        :url="route('admin.masterdata.quality_dashboard.index', ['entity_type' => $type->id, 'days' => $range->value])"
        target="_self"
        data-no-ajax-nav
        data-masterdata-type="{{ $type->id }}"
        :icon="$type->icon ?: 'icon-dashboard'"
        :icon-url="$type->libraryIcon?->url()"
        :icon-mask="$type->libraryIcon?->isVector() ?? true"
        :title="$type->name ?: $type->code"
        :class="$selectedId === $type->id ? '!border-primary-600' : ''"
    >
        <span class="block mb-2 text-xs font-semibold text-gray-600 dark:text-gray-300">{{ $type->code }}</span>

        @if ($latest === null)
            <span class="block">@lang('masterdata::app.quality-dashboard.index.no-snapshot')</span>
        @else
            @foreach (QualityMetric::cases() as $metric)
                @php
                    $delta = $metric->delta($latest, $previous);
                @endphp

                <span class="flex items-center justify-between gap-2 py-1">
                    <span>{{ $metric->label() }}</span>

                    <span class="flex items-center gap-1.5">
                        <span class="font-semibold text-gray-800 dark:text-white">
                            @if ($latest[$metric->value] === null)
                                @lang('masterdata::app.quality-dashboard.index.not-available')
                            @else
                                {{ trans('masterdata::app.quality-dashboard.index.percent', ['value' => number_format($latest[$metric->value], 1)]) }}
                            @endif
                        </span>

                        @if ($delta !== null)
                            <x-admin::badge :variant="$metric->deltaVariant($delta)">
                                {{ trans('masterdata::app.quality-dashboard.index.delta', ['value' => sprintf('%+.1f', $delta)]) }}
                            </x-admin::badge>
                        @endif
                    </span>
                </span>
            @endforeach

            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-2 text-xs">
                <span>{{ trans('masterdata::app.quality-dashboard.index.records', ['count' => $latest['record_count']]) }}</span>

                <span aria-hidden="true">&middot;</span>

                <span>{{ trans('masterdata::app.quality-dashboard.index.open-tasks', ['count' => $latest['open_tasks']]) }}</span>

                <span aria-hidden="true">&middot;</span>

                <span>{{ trans('masterdata::app.quality-dashboard.index.snapshot-date', ['date' => $latest['snapshot_date']]) }}</span>
            </span>
        @endif
    </x-admin::card>
@endforeach
