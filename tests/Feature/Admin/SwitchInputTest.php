<?php

use Webkul\MasterDataManagement\Models\SourceSystem;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\SourceSystemRepository;

beforeEach(function () {
    $this->loginAsAdmin();
});

it('reads a source system switch posted as the hidden zero plus the switch value', function (mixed $posted, bool $expected) {
    $system = app(SourceSystemRepository::class)->create(['code' => $this->uniqueCode('erp'), 'name' => 'ERP', 'type' => 'erp']);

    $this->putJson(route('admin.masterdata.source_systems.update', $system->id), [
        'name'                    => 'ERP',
        'type'                    => 'erp',
        'is_active'               => $posted,
        'requires_approval'       => $posted,
        'external_id_is_personal' => $posted,
    ])->assertOk();

    $system = SourceSystem::query()->findOrFail($system->id);

    expect($system->is_active)->toBe($expected)
        ->and($system->requires_approval)->toBe($expected)
        ->and($system->external_id_is_personal)->toBe($expected);
})->with([
    'switched on as a list'  => [['0', 'true'], true],
    'switched off as a list' => [['0', 'false'], false],
    'on as text'             => ['true', true],
    'off as text'            => ['false', false],
    'on as one'              => [1, true],
    'off as zero'            => [0, false],
]);

it('reads entity type switches posted as lists', function () {
    $type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('line')]);

    $this->putJson(route('admin.masterdata.entity_types.update', $type->id), [
        'is_hierarchical'   => ['0', 'true'],
        'is_scoped'         => ['0', 'false'],
        'approval_required' => ['0', 'true'],
        'settings'          => ['match_on_write' => ['0', 'true']],
    ])->assertOk();

    $type->refresh();

    expect($type->is_hierarchical)->toBeTrue()
        ->and($type->is_scoped)->toBeFalse()
        ->and($type->approval_required)->toBeTrue()
        ->and($type->settings['match_on_write'])->toBeTrue();
});

it('still rejects a switch that is not a boolean', function () {
    $system = app(SourceSystemRepository::class)->create(['code' => $this->uniqueCode('erp'), 'name' => 'ERP', 'type' => 'erp']);

    $this->putJson(route('admin.masterdata.source_systems.update', $system->id), ['name' => 'ERP', 'type' => 'erp', 'is_active' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_active');
});
