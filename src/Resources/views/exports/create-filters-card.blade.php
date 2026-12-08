<div
    id="mdm-export-filters-card"
    v-if="typeof entityType === 'string' && entityType.charAt(0) === '{' && JSON.parse(entityType).id === 'masterdata_records'"
    class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
>
    <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
        @lang('admin::app.settings.data-transfer.exports.create.filters')
    </p>

    <x-admin::data-transfer.filter-fields
        ::entity-type="entityType"
        :exporter-config="app(\Webkul\DataTransfer\Services\JobTypeGate::class)->visible('exporters')"
        :except="\Webkul\DataTransfer\Helpers\ExportFilterFields::knownList()"
        grid-class="grid grid-cols-2 max-sm:grid-cols-1 gap-x-5"
    />
</div>
