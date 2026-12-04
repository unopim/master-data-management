<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Enums\RecordStatus;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
use Webkul\MasterDataManagement\Models\Record;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

beforeEach(function () {
    $this->loginAsAdmin();

    $this->type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('club')]);

    $this->makeRecord = fn (string $code, RecordStatus $status = RecordStatus::Active, ?int $typeId = null) => Record::query()->forceCreate([
        'entity_type_id' => $typeId ?? $this->type->id,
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

    $this->save = function (Attribute $attribute, mixed $value, ?Product $product = null) {
        $product ??= Product::factory()->withInitialValues()->create();

        app(ProductRepository::class)->update(['values' => ['common' => [$attribute->code => $value]]], $product->id);

        return Product::find($product->id);
    };
});

it('saves the code of a live record on a single reference', function () {
    $attribute = ($this->makeAttribute)(false);
    ($this->makeRecord)('arsenal');

    expect(($this->save)($attribute, 'arsenal')->values['common'][$attribute->code])->toBe('arsenal');
});

it('saves several codes on a multiple reference', function () {
    $attribute = ($this->makeAttribute)(true);
    ($this->makeRecord)('arsenal');
    ($this->makeRecord)('chelsea');

    expect(($this->save)($attribute, ['arsenal', 'chelsea'])->values['common'][$attribute->code])->toBe('arsenal,chelsea');
});

it('saves a product that also carries channel and locale scoped values', function () {
    $attribute = ($this->makeAttribute)(false);
    ($this->makeRecord)('arsenal');

    $product = Product::factory()->withInitialValues()->create();

    app(ProductRepository::class)->update([
        'values' => [
            'common'                  => [$attribute->code => 'arsenal'],
            'channel_specific'        => ['default' => ['description' => 'Channel text']],
            'locale_specific'         => ['en_US' => ['meta_title' => 'Locale text']],
            'channel_locale_specific' => ['default' => ['en_US' => ['short_description' => 'Both text']]],
        ],
    ], $product->id);

    expect(Product::find($product->id)->values['common'][$attribute->code])->toBe('arsenal');
});

it('rejects a code that matches no record', function () {
    ($this->save)(($this->makeAttribute)(false), 'ghost');
})->throws(ValidationException::class);

it('rejects a retired record that is newly chosen', function () {
    ($this->makeRecord)('chelsea', RecordStatus::Retired);

    ($this->save)(($this->makeAttribute)(false), 'chelsea');
})->throws(ValidationException::class);

it('rejects a record of another entity type', function () {
    $other = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('league')]);
    ($this->makeRecord)('premier', RecordStatus::Active, $other->id);

    ($this->save)(($this->makeAttribute)(false), 'premier');
})->throws(ValidationException::class);

it('rejects several codes on a single reference', function () {
    ($this->makeRecord)('arsenal');
    ($this->makeRecord)('chelsea');

    ($this->save)(($this->makeAttribute)(false), ['arsenal', 'chelsea']);
})->throws(ValidationException::class);

it('keeps an unchanged code whose record was retired since it was chosen', function () {
    $attribute = ($this->makeAttribute)(false);
    $record = ($this->makeRecord)('arsenal');

    $product = ($this->save)($attribute, 'arsenal');

    $record->forceFill(['status' => RecordStatus::Retired->value])->save();

    expect(($this->save)($attribute, 'arsenal', $product)->values['common'][$attribute->code])->toBe('arsenal');
});

it('allows clearing the value', function () {
    $attribute = ($this->makeAttribute)(false);
    ($this->makeRecord)('arsenal');

    $product = ($this->save)($attribute, 'arsenal');

    expect(($this->save)($attribute, '', $product)->values['common'] ?? [])->not->toHaveKey($attribute->code);
});

it('renders the product control with the stored codes as labelled options', function (bool $multiple, string $value) {
    $attribute = ($this->makeAttribute)($multiple);
    ($this->makeRecord)('arsenal');
    ($this->makeRecord)('chelsea', RecordStatus::Retired);

    $html = view('masterdata::catalog.products.edit-reference', [
        'field'     => $attribute,
        'value'     => $value,
        'fieldName' => "values[common][{$attribute->code}]",
    ])->render();

    expect($html)->toContain('Arsenal')->toContain('v-async-select-handler');

    if ($multiple) {
        expect($html)->toContain('(retired)');
    }
})->with([
    'single'   => [false, 'arsenal'],
    'multiple' => [true, 'arsenal,chelsea'],
]);

it('looks the stored records up in a fixed number of queries however many codes are held', function () {
    $attribute = ($this->makeAttribute)(true);
    $codes = collect(range(1, 12))->map(fn (int $number): string => "club$number");
    $codes->each(fn (string $code) => ($this->makeRecord)($code));

    DB::enableQueryLog();

    $html = view('masterdata::catalog.products.edit-reference', [
        'field'     => $attribute,
        'value'     => $codes->implode(','),
        'fieldName' => "values[common][{$attribute->code}]",
    ])->render();

    $recordQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'mdm_records'));

    DB::disableQueryLog();

    expect($html)->toContain('Club12')
        ->and($recordQueries->count())->toBeGreaterThan(0)->toBeLessThanOrEqual(2);
});

it('shows the survivor label for a held code whose record was merged', function () {
    $attribute = ($this->makeAttribute)(false);
    $survivor = ($this->makeRecord)('arsenal');
    $merged = ($this->makeRecord)('gunners', RecordStatus::Merged);
    $merged->forceFill(['merged_into_id' => $survivor->id])->save();

    $html = view('masterdata::catalog.products.edit-reference', [
        'field'     => $attribute,
        'value'     => 'gunners',
        'fieldName' => "values[common][{$attribute->code}]",
    ])->render();

    expect($html)->toContain('Arsenal')->toContain('(merged)');
});
