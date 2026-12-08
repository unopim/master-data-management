<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListRepository;

beforeEach(function () {
    $this->attribute = Attribute::factory()->create(['code' => $this->uniqueCode('maker'), 'type' => 'select']);

    DB::table('attribute_options')->where('attribute_id', $this->attribute->id)->delete();

    $list = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('maker'), 'en_US' => ['name' => 'Maker']]);

    $this->link = CodeListAttributeLink::create(['code_list_id' => $list->id, 'attribute_id' => $this->attribute->id]);

    $this->addOption = function (string $code, ?string $label, bool $retired) {
        $id = DB::table('attribute_options')->insertGetId(['attribute_id' => $this->attribute->id, 'code' => $code, 'sort_order' => 1]);

        if ($label !== null) {
            DB::table('attribute_option_translations')->insert(['attribute_option_id' => $id, 'locale' => core()->getRequestedLocaleCode(), 'label' => $label]);
        }

        DB::table('mdm_code_list_option_states')->insert(['attribute_id' => $this->attribute->id, 'code_list_id' => $this->link->code_list_id, 'code' => $code, 'synced_at' => now(), 'retired_at' => $retired ? now() : null]);
    };

    $this->notice = fn (string $type, $value, $field = null) => view_render_event(
        'unopim.admin.products.dynamic-attribute-fields.control.'.$type.'.after',
        ['field' => $field ?? $this->attribute, 'value' => $value, 'fieldName' => 'values[common]['.$this->attribute->code.']'],
    );
});

it('shows a bracketed retired notice with the option label under a select that holds a retired option', function () {
    ($this->addOption)('old_maker', 'Old Maker', true);

    $html = ($this->notice)('select', json_encode(['id' => 1, 'code' => 'old_maker', 'label' => 'Old Maker']));

    expect($html)->toContain('(Retired: Old Maker)');
});

it('shows only the retired options of a multiselect and leaves the live ones out', function () {
    ($this->addOption)('old_maker', 'Old Maker', true);
    ($this->addOption)('new_maker', 'New Maker', false);

    $html = ($this->notice)('multiselect', json_encode([['code' => 'old_maker', 'label' => 'Old Maker'], ['code' => 'new_maker', 'label' => 'New Maker']]));

    expect($html)->toContain('Old Maker')->not->toContain('New Maker');
});

it('falls back to the code when a retired option has no label in the current locale', function () {
    ($this->addOption)('old_maker', null, true);

    expect(($this->notice)('select', json_encode(['code' => 'old_maker'])))->toContain('old_maker');
});

it('shows nothing when the selected option is not retired', function () {
    ($this->addOption)('new_maker', 'New Maker', false);

    expect(trim(($this->notice)('select', json_encode(['code' => 'new_maker']))))->toBe('');
});

it('shows nothing when nothing is selected', function () {
    ($this->addOption)('old_maker', 'Old Maker', true);

    expect(trim(($this->notice)('select', '')))->toBe('');
});

it('shows nothing for an attribute that is not linked to a code list', function () {
    $other = Attribute::factory()->create(['code' => $this->uniqueCode('plain'), 'type' => 'select']);

    DB::table('attribute_options')->insert(['attribute_id' => $other->id, 'code' => 'old_maker', 'sort_order' => 1]);

    expect(trim(($this->notice)('select', json_encode(['code' => 'old_maker']), $other)))->toBe('');
});

it('does not add a notice under other field types', function () {
    ($this->addOption)('old_maker', 'Old Maker', true);

    expect(trim(($this->notice)('text', 'old_maker')))->toBe('');
});
