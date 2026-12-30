<?php

use Illuminate\Validation\ValidationException;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\FieldRepository;
use Webkul\MasterDataManagement\Services\FieldService;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleExporter;
use Webkul\MasterDataManagement\Services\RecordFormBuilder;
use Webkul\MasterDataManagement\Services\RecordWriter;
use Webkul\Measurement\Models\MeasurementFamily;

beforeEach(function () {
    $this->family = $this->uniqueCode('weight');

    MeasurementFamily::query()->create([
        'code'          => $this->family,
        'name'          => 'QA Weight',
        'standard_unit' => 'KG',
        'units'         => [
            ['code' => 'KG', 'symbol' => 'kg', 'labels' => ['en_US' => 'Kilogram']],
            ['code' => 'G', 'symbol' => 'g', 'labels' => ['en_US' => 'Gram']],
        ],
    ]);

    $this->type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('pump')]);

    $this->field = fn (array $attributes = []) => app(FieldService::class)->create($this->type, $attributes + [
        'code'               => 'weight',
        'type'               => 'measurement',
        'measurement_family' => $this->family,
        'measurement_unit'   => 'KG',
    ]);

    $this->write = fn (array $weight) => app(RecordWriter::class)->create($this->type, ['label' => 'Pump', 'values' => ['common' => ['weight' => $weight]]], null);

    $this->input = fn (array $attributes = []) => $attributes + ['code' => 'weight', 'type' => 'measurement', 'label' => ['en_US' => 'Weight']];
});

it('lets measurement routes use a unit code without resolving an MDM code', function () {
    $this->loginAsAdmin();

    $family = MeasurementFamily::query()->where('code', $this->family)->firstOrFail();
    $parameters = ['familyId' => $family->id, 'code' => 'G'];

    $this->getJson(route('admin.measurement.families.units.edit', $parameters))
        ->assertOk()
        ->assertJsonPath('data.code', 'G');

    $this->deleteJson(route('admin.measurement.families.units.delete', $parameters))->assertOk();
});

it('stores the measurement family and default unit of a new field', function () {
    $this->loginAsAdmin();

    $this->postJson(route('admin.masterdata.fields.store', $this->type->id), ($this->input)(['measurement_family' => $this->family, 'measurement_unit' => 'G']))
        ->assertOk();

    $field = app(FieldRepository::class)->findOneWhere(['entity_type_id' => $this->type->id, 'code' => 'weight']);

    expect($field->measurement_family)->toBe($this->family)->and($field->measurement_unit)->toBe('G');
});

it('requires a known family and a unit of that family on a new measurement field', function (array $input, string $errorKey) {
    $this->loginAsAdmin();

    $input = array_map(fn (?string $value) => $value === 'FAMILY' ? $this->family : $value, $input);

    $this->postJson(route('admin.masterdata.fields.store', $this->type->id), ($this->input)($input))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorKey);
})->with([
    'no family'      => [[], 'measurement_family'],
    'unknown family' => [['measurement_family' => 'nope'], 'measurement_family'],
    'foreign unit'   => [['measurement_family' => 'FAMILY', 'measurement_unit' => 'METER'], 'measurement_unit'],
]);

it('refuses to change the family once a record holds a value', function () {
    $this->loginAsAdmin();
    $field = ($this->field)();
    ($this->write)(['value' => '5', 'unit' => 'KG']);

    MeasurementFamily::query()->create(['code' => $other = $this->uniqueCode('length'), 'name' => 'Length', 'standard_unit' => 'M', 'units' => [['code' => 'M', 'symbol' => 'm']]]);

    $url = route('admin.masterdata.fields.update', ['entityTypeId' => $this->type->id, 'id' => $field->id]);

    $this->putJson($url, ['measurement_family' => $other, 'measurement_unit' => 'M'])->assertJsonValidationErrors('measurement_family');
    $this->putJson($url, ['measurement_family' => ''])->assertJsonValidationErrors('measurement_family');
    $this->putJson($url, ['measurement_family' => $this->family, 'measurement_unit' => 'G'])->assertOk();

    expect($field->refresh()->measurement_unit)->toBe('G');
});

it('still saves an older measurement field that has no family', function () {
    $this->loginAsAdmin();
    $field = ($this->field)(['measurement_family' => null, 'measurement_unit' => null]);

    $this->putJson(route('admin.masterdata.fields.update', ['entityTypeId' => $this->type->id, 'id' => $field->id]), ['position' => 4])->assertOk();

    expect(($this->write)(['value' => '5', 'unit' => 'any'])->values['common']['weight'])->toBe(['value' => '5', 'unit' => 'any']);
});

it('accepts only units of the field family on a record', function () {
    ($this->field)();

    expect(($this->write)(['value' => '5', 'unit' => 'G'])->values['common']['weight'])->toBe(['value' => '5', 'unit' => 'G']);

    expect(fn () => ($this->write)(['value' => '5', 'unit' => 'kilo']))->toThrow(ValidationException::class);
});

it('stores a unit symbol on a record as the unit code', function () {
    ($this->field)();

    expect(($this->write)(['value' => '5', 'unit' => 'g'])->values['common']['weight'])->toBe(['value' => '5', 'unit' => 'G']);
});

it('rejects a symbol in another letter case or shared by two units', function (string $unit) {
    MeasurementFamily::query()->create([
        'code'          => $shared = $this->uniqueCode('mass'),
        'name'          => 'Mass',
        'standard_unit' => 'TON',
        'units'         => [['code' => 'TON', 'symbol' => 't'], ['code' => 'TONNE', 'symbol' => 't'], ['code' => 'MILLIGRAM', 'symbol' => 'mg']],
    ]);

    ($this->field)(['measurement_family' => $shared, 'measurement_unit' => 'TON']);

    expect(fn () => ($this->write)(['value' => '5', 'unit' => $unit]))->toThrow(ValidationException::class);
})->with(['shared symbol' => 't', 'other letter case' => 'Mg']);

it('counts an untouched default unit without a value as empty', function () {
    ($this->field)();

    expect(($this->write)(['value' => null, 'unit' => 'KG'])->values['common']['weight'])->toBeNull();
    expect(fn () => ($this->write)(['value' => null, 'unit' => 'G']))->toThrow(ValidationException::class);
});

it('offers the family units on the record form with the default preselected', function () {
    ($this->field)();

    $control = app(RecordFormBuilder::class)->groups($this->type)[0]['fields'][0];

    expect(array_column($control['options'], 'id'))->toBe(['KG', 'G'])
        ->and($control['options'][0]['label'])->toBe('Kilogram (kg)')
        ->and($control['value'])->toBe(['value' => null, 'unit' => 'KG']);
});

it('carries the family and default unit in the exported model', function () {
    ($this->field)();

    $row = app(ModelBundleExporter::class)->export([$this->type->code])['entity_types'][0]['fields'][0];

    expect($row['measurement_family'])->toBe($this->family)->and($row['measurement_unit'])->toBe('KG');
});
