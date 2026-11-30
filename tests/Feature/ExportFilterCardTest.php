<?php

use Webkul\DataTransfer\Helpers\ExportFilterFields;

it('opts the record exporter into the generic export filters card', function () {
    expect(ExportFilterFields::usesGenericCard(config('exporters.masterdata_records')))->toBeTrue();
});

it('adds the master data filters card to the export create page for a freshly picked type', function () {
    $this->loginAsAdmin();

    $this->get(route('admin.settings.data_transfer.exports.create'))
        ->assertOk()
        ->assertSee('id="mdm-export-filters-card"', false)
        ->assertSee('except="'.ExportFilterFields::knownList().'"', false);
});

it('serves the record statuses to the export filter as async options and restores saved ones by code', function () {
    $this->loginAsAdmin();

    $field = collect(config('exporters.masterdata_records.filters.fields'))->firstWhere('name', 'statuses');

    expect($field['async'])->toBeTrue()
        ->and($field['list_route'])->toBe('admin.masterdata.exports.filters.statuses');

    $all = collect($this->getJson(route('admin.masterdata.exports.filters.statuses'))->assertOk()->json('options'))->pluck('code');

    expect($all->all())->toBe(['draft', 'active', 'retired', 'merged', 'erased']);

    $restored = $this->getJson(route('admin.masterdata.exports.filters.statuses', ['identifiers' => ['values' => 'active,retired']]))
        ->assertOk()
        ->json('options');

    expect(collect($restored)->pluck('code')->all())->toBe(['active', 'retired'])
        ->and($restored[0]['label'])->toBe('Active');
});

it('refuses the status filter options to admins who may not export', function () {
    $this->loginWithPermissions('custom', ['dashboard']);

    $this->getJson(route('admin.masterdata.exports.filters.statuses'))->assertForbidden();
});
