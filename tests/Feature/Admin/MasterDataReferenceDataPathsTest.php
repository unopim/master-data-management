<?php

use Illuminate\Support\Facades\Validator;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Services\AttributeNormalizerFactory;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer as ProductImporter;
use Webkul\DataTransfer\Models\JobTrackProxy;
use Webkul\MasterDataManagement\Enums\RecordStatus;
use Webkul\MasterDataManagement\Importers\Product\ReferenceAwareImporter;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
use Webkul\MasterDataManagement\Models\Record;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Rules\MasterDataReferenceCodes;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

beforeEach(function () {
    $this->loginAsAdmin();

    $this->type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('club')]);

    $this->makeRecord = fn (string $code, RecordStatus $status = RecordStatus::Active) => Record::query()->forceCreate([
        'entity_type_id' => $this->type->id,
        'code'           => $code,
        'label'          => ucfirst($code),
        'status'         => $status->value,
        'values'         => [],
    ]);

    $this->makeAttribute = function (bool $multiple) {
        $attribute = Attribute::factory()->create(['type' => 'master_data_reference']);

        AttributeMasterDataReference::query()->create([
            'attribute_id'   => $attribute->id,
            'entity_type_id' => $this->type->id,
            'multiple'       => $multiple,
        ]);

        return $attribute;
    };

    $this->passes = fn (bool $multiple, mixed $value): bool => Validator::make(
        ['ref' => $value],
        ['ref' => [new MasterDataReferenceCodes($this->type->id, $multiple)]],
    )->passes();
});

it('resolves the product importer with the reference aware subclass', function () {
    expect(app(ProductImporter::class))
        ->toBeInstanceOf(ReferenceAwareImporter::class)
        ->toBeInstanceOf(ProductImporter::class);
});

it('adds the code rule to master data reference columns only when the importer builds its row rules', function () {
    $reference = ($this->makeAttribute)(true);
    $plain = Attribute::factory()->create(['type' => 'text']);
    $family = Product::factory()->withInitialValues()->create()->attribute_family;
    $family->attributeFamilyGroupMappings()->first()?->customAttributes()->syncWithoutDetaching([$reference->id, $plain->id]);

    $importer = app(ProductImporter::class);

    (new ReflectionProperty($importer, 'import'))->setValue($importer, new (JobTrackProxy::modelClass()));

    $rules = $importer->getValidationRules(['type' => 'simple', 'attribute_family' => $family->code]);

    expect(collect($rules[$reference->code])->contains(fn ($rule) => $rule instanceof MasterDataReferenceCodes))->toBeTrue()
        ->and(collect($rules[$plain->code] ?? [])->contains(fn ($rule) => $rule instanceof MasterDataReferenceCodes))->toBeFalse();
});

it('rejects an imported code that matches no record', function () {
    ($this->makeRecord)('arsenal');

    expect(($this->passes)(false, 'arsenal'))->toBeTrue()
        ->and(($this->passes)(false, 'ghost'))->toBeFalse();
});

it('rejects an imported multiple value when any code is unknown', function () {
    ($this->makeRecord)('arsenal');
    ($this->makeRecord)('chelsea');

    expect(($this->passes)(true, 'arsenal,chelsea'))->toBeTrue()
        ->and(($this->passes)(true, 'arsenal, chelsea'))->toBeTrue()
        ->and(($this->passes)(true, 'arsenal,ghost'))->toBeFalse();
});

it('rejects several imported codes on a single reference', function () {
    ($this->makeRecord)('arsenal');
    ($this->makeRecord)('chelsea');

    expect(($this->passes)(false, 'arsenal,chelsea'))->toBeFalse();
});

it('accepts an imported code whose record was retired so an earlier export imports again', function () {
    ($this->makeRecord)('arsenal', RecordStatus::Retired);

    expect(($this->passes)(false, 'arsenal'))->toBeTrue();
});

it('exports and serves the stored codes unchanged', function (bool $multiple, string $stored) {
    $attribute = ($this->makeAttribute)($multiple);

    expect(app(AttributeNormalizerFactory::class)->getNormalizer('master_data_reference')->normalize($stored, $attribute))->toBe($stored);
})->with([
    'single'   => [false, 'arsenal'],
    'multiple' => [true, 'arsenal,chelsea'],
]);

it('copies a product that holds a retired record without failing', function () {
    $attribute = ($this->makeAttribute)(false);
    $record = ($this->makeRecord)('arsenal');
    $product = Product::factory()->withInitialValues()->create();

    app(ProductRepository::class)->update(['values' => ['common' => [$attribute->code => 'arsenal']]], $product->id);

    $record->forceFill(['status' => RecordStatus::Retired->value])->save();

    $copy = app(ProductRepository::class)->copy($product->id);

    expect(Product::find($copy->id)->values['common'][$attribute->code])->toBe('arsenal');
});

it('filters the product grid by the stored codes as a text column', function () {
    expect(Attribute::factory()->make(['type' => 'master_data_reference'])->getFilterType())->toBe('string');
});
