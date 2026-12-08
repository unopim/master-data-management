<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Enums\EntityTypeStatus;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;

beforeEach(function () {
    $this->loginAsAdmin();

    $this->type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('club')]);

    $this->store = fn (array $overrides = []) => $this->postJson(route('admin.catalog.attributes.store'), $overrides + [
        'code'                          => $this->uniqueCode('club_ref'),
        'type'                          => 'master_data_reference',
        'master_data_entity_type_id'    => $this->type->id,
        'master_data_selection'         => 'single',
    ]);
});

it('registers master_data_reference as an attribute type', function () {
    expect(config('attribute_types'))->toHaveKey('master_data_reference')
        ->and(config('attribute_types.master_data_reference.key'))->toBe('master_data_reference');
});

it('creates a single record reference attribute with its entity type', function () {
    $code = $this->uniqueCode('club_ref');

    ($this->store)(['code' => $code])->assertRedirect();

    $attribute = Attribute::query()->where('code', $code)->firstOrFail();
    $reference = AttributeMasterDataReference::query()->where('attribute_id', $attribute->id)->firstOrFail();

    expect($attribute->type)->toBe('master_data_reference')
        ->and($reference->entity_type_id)->toBe($this->type->id)
        ->and($reference->multiple)->toBeFalse();
});

it('creates a multiple record reference attribute', function () {
    $code = $this->uniqueCode('sponsors');

    ($this->store)(['code' => $code, 'master_data_selection' => 'multiple'])->assertRedirect();

    $attributeId = Attribute::query()->where('code', $code)->value('id');

    expect(AttributeMasterDataReference::query()->where('attribute_id', $attributeId)->value('multiple'))->toBeTrue();
});

it('rejects a master data reference attribute without an entity type and creates nothing', function () {
    $code = $this->uniqueCode('club_ref');

    ($this->store)(['code' => $code, 'master_data_entity_type_id' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('master_data_entity_type_id');

    expect(Attribute::query()->where('code', $code)->exists())->toBeFalse();
});

it('rejects an entity type that does not exist', function () {
    ($this->store)(['master_data_entity_type_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('master_data_entity_type_id');
});

it('rejects an archived entity type', function () {
    $this->type->forceFill(['status' => EntityTypeStatus::Archived])->save();

    ($this->store)()
        ->assertUnprocessable()
        ->assertJsonValidationErrors('master_data_entity_type_id');
});

it('rejects an unknown selection mode', function () {
    ($this->store)(['master_data_selection' => 'many'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('master_data_selection');
});

it('ignores the entity type fields for other attribute types', function () {
    $code = $this->uniqueCode('plain');

    $this->postJson(route('admin.catalog.attributes.store'), [
        'code'                       => $code,
        'type'                       => 'text',
        'master_data_entity_type_id' => $this->type->id,
        'master_data_selection'      => 'single',
    ])->assertRedirect();

    $attributeId = Attribute::query()->where('code', $code)->value('id');

    expect(AttributeMasterDataReference::query()->where('attribute_id', $attributeId)->exists())->toBeFalse();
});

it('keeps the entity type and selection locked when the attribute is updated', function () {
    ($this->store)(['code' => $code = $this->uniqueCode('club_ref')]);

    $attribute = Attribute::query()->where('code', $code)->firstOrFail();
    $other = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('sponsor')]);

    $this->putJson(route('admin.catalog.attributes.update', $attribute->id), [
        'code'                       => $code,
        'type'                       => 'master_data_reference',
        'master_data_entity_type_id' => $other->id,
        'master_data_selection'      => 'multiple',
    ])->assertRedirect();

    $reference = AttributeMasterDataReference::query()->where('attribute_id', $attribute->id)->firstOrFail();

    expect($reference->entity_type_id)->toBe($this->type->id)
        ->and($reference->multiple)->toBeFalse();
});

it('deletes the reference configuration with the attribute', function () {
    ($this->store)(['code' => $code = $this->uniqueCode('club_ref')]);

    $attributeId = Attribute::query()->where('code', $code)->value('id');

    Attribute::query()->whereKey($attributeId)->delete();

    expect(AttributeMasterDataReference::query()->where('attribute_id', $attributeId)->exists())->toBeFalse();
});
