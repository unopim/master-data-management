@if (bouncer()->hasPermission('masterdata.entity_types.model_export'))
    @php($export = resolve(\Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportTracker::class)->downloadableExport((int) $id, (int) auth()->guard('admin')->id()))

    @if ($export)
        <div class="flex gap-2 mb-2">
            <a
                class="secondary-button"
                href="{{ route('admin.masterdata.model_transfer.download', ['export' => $export]) }}"
                target="_blank"
            >
                @lang('admin::app.settings.data-transfer.exports.export.download-created-file')
            </a>
        </div>
    @endif
@endif
