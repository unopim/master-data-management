<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListRepository;

beforeEach(function () {
    $this->loginAsAdmin();

    $this->attribute = Attribute::factory()->create(['code' => $this->uniqueCode('maker'), 'type' => 'select']);

    DB::table('attribute_options')->where('attribute_id', $this->attribute->id)->delete();

    $this->list = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('maker'), 'en_US' => ['name' => 'Maker']]);

    $this->retire = function (string $code, ?string $label = null) {
        $id = DB::table('attribute_options')->insertGetId(['attribute_id' => $this->attribute->id, 'code' => $code, 'sort_order' => 1]);

        if ($label !== null) {
            DB::table('attribute_option_translations')->insert(['attribute_option_id' => $id, 'locale' => core()->getRequestedLocaleCode(), 'label' => $label]);
        }

        DB::table('mdm_code_list_option_states')->insert(['attribute_id' => $this->attribute->id, 'code_list_id' => $this->list->id, 'code' => $code, 'synced_at' => now(), 'retired_at' => now()]);
    };

    $this->card = fn ($attribute = null) => view_render_event('unopim.admin.catalog.attributes.edit.card.accordian.configuration.configuration.after', ['attribute' => $attribute ?? $this->attribute]);
});

it('shows the linked code list, its sync status and the retired options of the attribute', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id, 'status' => 'synced', 'last_synced_at' => now(), 'retired_count' => 1]);
    ($this->retire)('old_maker', 'Old Maker');

    $html = ($this->card)();

    expect($html)
        ->toContain($this->list->code)
        ->toContain(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->toContain(trans('masterdata::app.code-lists.attribute-sync.statuses.synced'))
        ->toContain('Old Maker')
        ->toContain('old_maker');
});

it('puts the hint above the linked code list and the retired options', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);
    ($this->retire)('old_maker', 'Old Maker');

    $html = ($this->card)();

    $hint = strpos($html, trans('masterdata::app.attribute-card.hint'));

    expect($hint)->not->toBeFalse()
        ->and($hint)->toBeLessThan(strpos($html, trans('masterdata::app.attribute-card.linked')))
        ->and($hint)->toBeLessThan(strpos($html, 'Old Maker'));
});

it('lists at most twenty retired options and counts the rest', function () {
    foreach (range(1, 23) as $i) {
        ($this->retire)(sprintf('old_%02d', $i));
    }

    $html = ($this->card)();

    expect($html)->toContain('old_20')->not->toContain('old_21')
        ->toContain(trans('masterdata::app.attribute-card.more', ['count' => 3]));
});

it('shows the linked list without a retired section when no option is retired', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $html = ($this->card)();

    expect($html)->toContain($this->list->code)->not->toContain(trans('masterdata::app.attribute-card.retired', ['count' => 0]));
});

it('shows nothing for an attribute that has no link and no retired option', function () {
    expect(trim(($this->card)()))->toBe('');
});

it('shows nothing for an attribute that is not a select or multiselect', function () {
    $text = Attribute::factory()->create(['code' => $this->uniqueCode('note'), 'type' => 'text']);

    expect(trim(($this->card)($text)))->toBe('');
});

it('shows the code list name as plain text to a role that cannot edit code lists', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $this->loginWithPermissions('custom', ['dashboard', 'catalog', 'catalog.attributes', 'catalog.attributes.edit']);

    $html = ($this->card)();

    expect($html)->toContain($this->list->code)->not->toContain(route('admin.masterdata.code_lists.edit', $this->list->id));
});
