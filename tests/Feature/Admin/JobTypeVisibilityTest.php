<?php

use Webkul\DataTransfer\Services\JobTypeGate;

it('offers the master data and platform job types but no catalog ones when the platform runs master data alone', function () {
    $this->setPlatformModules('mdm');

    $gate = app(JobTypeGate::class);

    $masterData = ['masterdata_records', 'masterdata_xrefs', 'masterdata_code_lists'];
    $catalog = ['products', 'categories', 'category-fields', 'attribute-families', 'product-associations'];
    $platform = ['users', 'roles', 'channels', 'locales', 'currencies'];
    $attributes = ['attributes', 'attribute-groups', 'attribute-options'];

    expect(array_keys($gate->visible('importers')))->toEqualCanonicalizing([...$masterData, ...$platform])
        ->and(array_keys($gate->visible('exporters')))->toContain('masterdata_records')->not->toContain(...$catalog, ...$attributes)
        ->and($gate->hides('products'))->toBeTrue()
        ->and($gate->hides('masterdata_records'))->toBeFalse();

    foreach ([...$catalog, ...$attributes] as $type) {
        expect($gate->hides($type))->toBeTrue();
    }

    foreach ($platform as $type) {
        expect($gate->hides($type))->toBeFalse();
    }
});

it('offers the catalog and master data job types together when both modules run', function () {
    $this->setPlatformModules(['pim', 'mdm']);

    $gate = app(JobTypeGate::class);

    $catalog = ['products', 'categories', 'attributes', 'attribute-groups', 'attribute-options', 'locales', 'channels', 'currencies', 'roles', 'users'];

    expect(array_keys($gate->visible('importers')))->toContain(...$catalog, ...['masterdata_records', 'masterdata_xrefs', 'masterdata_code_lists'])
        ->and(array_keys($gate->visible('exporters')))->toContain(...$catalog, ...['masterdata_records'])
        ->and($gate->hidden('importers'))->toBe([])
        ->and($gate->hidden('exporters'))->toBe([]);
});

it('lists the master data and platform types but not the catalog ones in the create import type dropdown in master data mode', function () {
    $this->setPlatformModules('mdm');

    $this->loginAsAdmin();

    $this->get(route('admin.settings.data_transfer.imports.create'))
        ->assertOk()
        ->assertSee('{&quot;id&quot;:&quot;masterdata_records&quot;', false)
        ->assertDontSee('{&quot;id&quot;:&quot;products&quot;', false)
        ->assertSee('{&quot;id&quot;:&quot;users&quot;', false)
        ->assertDontSee('{&quot;id&quot;:&quot;attributes&quot;', false);
});
