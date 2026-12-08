<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Jobs\SyncCodeListOptions;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListRepository;
use Webkul\MasterDataManagement\Repositories\CodeRepository;
use Webkul\MasterDataManagement\Services\CodeListOptionSync;
use Webkul\MasterDataManagement\Services\CodeListPublisher;

beforeEach(function () {
    Queue::fake();

    $this->loginAsAdmin();

    $this->attribute = Attribute::factory()->create(['code' => $this->uniqueCode('brand'), 'type' => 'select']);

    $this->list = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('brand'), 'en_US' => ['name' => 'Brand']]);

    $this->save = fn (array $link, $list = null) => $this->putJson(route('admin.masterdata.code_lists.update', ($list ?? $this->list)->id), [
        'owner'        => 'Ops',
        'translations' => [config('masterdata.default_locale') => ['name' => 'Brand']],
    ] + $link);
});

it('links an attribute to the code list with sync switched on when the settings are saved', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1])->assertOk();

    $link = CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->firstOrFail();

    expect($link->attribute_id)->toBe($this->attribute->id)
        ->and($link->sync_enabled)->toBeTrue();
});

it('switches sync off while keeping the link', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 0])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->value('sync_enabled'))->toBeFalse();
});

it('removes the link when the attribute is cleared', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);

    ($this->save)(['attribute_id' => '', 'sync_enabled' => 1])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->exists())->toBeFalse();
});

it('starts the sync status over when the link points to another attribute', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);

    CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->update(['status' => 'synced', 'option_count' => 5]);

    $other = Attribute::factory()->create(['code' => $this->uniqueCode('color'), 'type' => 'multiselect']);

    ($this->save)(['attribute_id' => $other->id, 'sync_enabled' => 1])->assertOk();

    $link = CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->firstOrFail();

    expect($link->attribute_id)->toBe($other->id)
        ->and($link->status)->toBeNull()
        ->and($link->option_count)->toBe(0);
});

it('refuses an attribute that is not a select or multiselect', function () {
    $text = Attribute::factory()->create(['code' => $this->uniqueCode('note'), 'type' => 'text']);

    ($this->save)(['attribute_id' => $text->id, 'sync_enabled' => 1])->assertUnprocessable()->assertJsonValidationErrors('attribute_id');

    expect(CodeListAttributeLink::query()->count())->toBe(0);
});

it('refuses an attribute that another code list already feeds', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);

    $second = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('other'), 'en_US' => ['name' => 'Other']]);

    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1], $second)->assertUnprocessable()->assertJsonValidationErrors('attribute_id');
});

it('refuses an attribute id that does not exist', function () {
    ($this->save)(['attribute_id' => 99999999, 'sync_enabled' => 1])->assertUnprocessable()->assertJsonValidationErrors('attribute_id');
});

it('leaves the link alone when the form does not send the attribute field', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);

    ($this->save)([])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->exists())->toBeTrue();
});

it('lists only select and multiselect attributes that no other code list uses, plus the one of this list', function () {
    $mine = Attribute::factory()->create(['code' => $this->uniqueCode('mine'), 'type' => 'select']);
    $taken = Attribute::factory()->create(['code' => $this->uniqueCode('taken'), 'type' => 'multiselect']);
    $text = Attribute::factory()->create(['code' => $this->uniqueCode('text'), 'type' => 'text']);

    $second = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('other'), 'en_US' => ['name' => 'Other']]);
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $mine->id]);
    CodeListAttributeLink::create(['code_list_id' => $second->id, 'attribute_id' => $taken->id]);

    $codes = collect($this->getJson(route('admin.masterdata.code_lists.attribute_options', $this->list->id))->assertOk()->json('options'))->pluck('label');

    expect($codes)->toContain($mine->code, $this->attribute->code)
        ->not->toContain($taken->code)
        ->not->toContain($text->code);
});

it('labels each attribute option with its name and code, or the code alone when it has no name', function () {
    $named = Attribute::factory()->create(['code' => $this->uniqueCode('named'), 'type' => 'select']);

    DB::table('attribute_translations')->updateOrInsert(['attribute_id' => $named->id, 'locale' => core()->getRequestedLocaleCode()], ['name' => 'Fancy Brand']);
    DB::table('attribute_translations')->where('attribute_id', $this->attribute->id)->delete();

    $options = collect($this->getJson(route('admin.masterdata.code_lists.attribute_options', $this->list->id))->assertOk()->json('options'));

    expect($options->firstWhere('id', $named->id)['label'])->toBe('Fancy Brand ('.$named->code.')')
        ->and($options->firstWhere('id', $this->attribute->id)['label'])->toBe($this->attribute->code);
});

it('finds an attribute by its name as well as its code', function () {
    $named = Attribute::factory()->create(['code' => $this->uniqueCode('named'), 'type' => 'select']);

    DB::table('attribute_translations')->updateOrInsert(['attribute_id' => $named->id, 'locale' => core()->getRequestedLocaleCode()], ['name' => 'Zebra Stripes']);

    $options = $this->getJson(route('admin.masterdata.code_lists.attribute_options', $this->list->id).'?query=Zebra')->assertOk()->json('options');

    expect(array_column($options, 'id'))->toBe([$named->id]);
});

it('shows the link fields and the sync status on the edit page', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id, 'status' => 'failed', 'last_synced_at' => now(), 'last_error' => 'No published version.']);

    $this->get(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->assertOk()
        ->assertSee(trans('masterdata::app.code-lists.attribute-sync.attribute'))
        ->assertSee(trans('masterdata::app.code-lists.attribute-sync.sync-enabled'))
        ->assertSee(trans('masterdata::app.code-lists.attribute-sync.statuses.failed'))
        ->assertSee(trans('masterdata::app.code-lists.attribute-sync.retry'), false)
        ->assertSee('No published version.');
});

it('does not show the link fields on the create page', function () {
    $this->get(route('admin.masterdata.code_lists.create'))
        ->assertOk()
        ->assertDontSee(trans('masterdata::app.code-lists.attribute-sync.sync-enabled'));
});

it('queues a sync when Sync now is used on a linked code list', function () {
    $link = CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertOk();

    Queue::assertPushed(SyncCodeListOptions::class, fn (SyncCodeListOptions $job) => $job->linkId === $link->id);

    expect($link->refresh()->status)->toBe(CodeListAttributeLink::STATUS_QUEUED);
});

it('refuses Sync now on a code list without a link', function () {
    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertUnprocessable();

    Queue::assertNothingPushed();
});

it('forbids a role without the sync permission from using Sync now', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $this->loginWithPermissions('custom', ['dashboard', 'masterdata', 'masterdata.code_lists', 'masterdata.code_lists.edit']);

    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertForbidden();

    Queue::assertNothingPushed();
});

it('forbids a role without the edit permission from saving a link', function () {
    $this->loginWithPermissions('custom', ['dashboard', 'masterdata', 'masterdata.code_lists']);

    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1])->assertForbidden();

    expect(DB::table('mdm_code_list_attribute_links')->count())->toBe(0);
});

it('redirects a guest away from Sync now', function () {
    auth()->guard('admin')->logout();

    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertRedirect(route('admin.session.create'));
});

/**
 * Publish the codes into the list and sync them into the attribute it is linked to.
 */
function syncCodes($test, array $codes): void
{
    $repository = app(CodeListRepository::class);

    $draft = $test->list->versions()->where('status', 'draft')->first() ?? $repository->createDraftFrom($test->list);

    $draft->codes()->delete();

    foreach ($codes as $code) {
        app(CodeRepository::class)->create(['version_id' => $draft->id, 'code' => $code, 'en_US' => ['label' => ucfirst($code)]]);
    }

    app(CodeListPublisher::class)->publish($draft);

    app(CodeListOptionSync::class)->sync(CodeListAttributeLink::query()->where('code_list_id', $test->list->id)->firstOrFail());
}

$pickerCodes = fn ($test, int $attributeId) => collect($test->getJson(route('admin.catalog.options.fetch-all', ['entityName' => 'attribute', 'attributeId' => $attributeId]))->assertOk()->json('options'))->pluck('code')->all();

it('releases the retired options of the old attribute when the link moves to another attribute', function () use ($pickerCodes) {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);
    syncCodes($this, ['acme']);

    expect($pickerCodes($this, $this->attribute->id))->not->toContain('zeta');

    $other = Attribute::factory()->create(['code' => $this->uniqueCode('color'), 'type' => 'select']);

    ($this->save)(['attribute_id' => $other->id, 'sync_enabled' => 1])->assertOk();

    expect($pickerCodes($this, $this->attribute->id))->toContain('acme', 'zeta')
        ->and(DB::table('mdm_code_list_option_states')->where('attribute_id', $this->attribute->id)->count())->toBe(0);
});

it('releases the retired options when the link is removed', function () use ($pickerCodes) {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);
    syncCodes($this, ['acme']);

    ($this->save)(['attribute_id' => '', 'sync_enabled' => 1])->assertOk();

    expect($pickerCodes($this, $this->attribute->id))->toContain('acme', 'zeta');
});

it('releases the retired options of the attribute when the code list is deleted', function () use ($pickerCodes) {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);
    syncCodes($this, ['acme']);

    $this->deleteJson(route('admin.masterdata.code_lists.destroy', $this->list->id))->assertOk();

    expect($pickerCodes($this, $this->attribute->id))->toContain('acme', 'zeta')
        ->and(DB::table('mdm_code_list_option_states')->where('attribute_id', $this->attribute->id)->count())->toBe(0);
});

it('leaves the live options of the old attribute as ordinary options after the link moves', function () use ($pickerCodes) {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);

    $other = Attribute::factory()->create(['code' => $this->uniqueCode('color'), 'type' => 'select']);

    ($this->save)(['attribute_id' => $other->id, 'sync_enabled' => 1]);

    expect($pickerCodes($this, $this->attribute->id))->toContain('acme', 'zeta');
});

it('offers a retired option again when the same attribute is linked back and its code returns', function () use ($pickerCodes) {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);
    syncCodes($this, ['acme']);
    ($this->save)(['attribute_id' => '', 'sync_enabled' => 1]);

    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1]);
    syncCodes($this, ['acme', 'zeta']);

    expect($pickerCodes($this, $this->attribute->id))->toContain('acme', 'zeta');
});

it('hides the link fields on the edit page when PIM is switched off', function () {
    $this->setPlatformModules('mdm');

    $this->get(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->assertOk()
        ->assertDontSee(trans('masterdata::app.code-lists.attribute-sync.sync-enabled'));
});

it('does not save a link when PIM is switched off', function () {
    $this->setPlatformModules('mdm');

    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 1])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->exists())->toBeFalse();
});

it('refuses Sync now and the attribute picker when PIM is switched off', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $this->setPlatformModules('mdm');

    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertNotFound();
    $this->getJson(route('admin.masterdata.code_lists.attribute_options', $this->list->id))->assertNotFound();

    Queue::assertNothingPushed();
});

it('accepts the hidden zero and the switch value arriving as a list when sync is switched off', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => ['0']])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->value('sync_enabled'))->toBeFalse();
});

it('reads the last value of the list as the switch state when sync is switched on', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => ['0', '1']])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->value('sync_enabled'))->toBeTrue();
});

it('accepts the switches sent as the text false when they are switched off', function () {
    ($this->save)(['attribute_id' => $this->attribute->id, 'sync_enabled' => 'false', 'is_versioned' => 'false'])->assertOk();

    expect(CodeListAttributeLink::query()->where('code_list_id', $this->list->id)->value('sync_enabled'))->toBeFalse()
        ->and($this->list->refresh()->is_versioned)->toBeFalse();
});

it('accepts the versioned switch arriving as a list', function () {
    ($this->save)(['is_versioned' => ['0']])->assertOk();

    expect($this->list->refresh()->is_versioned)->toBeFalse();
});

it('still refuses a switch value that is not a boolean', function () {
    ($this->save)(['sync_enabled' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('sync_enabled');
});

it('renders the sync switch disabled and off while no attribute is linked', function () {
    $this->get(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->assertOk()
        ->assertSee(':initially-linked="false"', false)
        ->assertSee(':disabled="! linked"', false);
});

it('starts the sync switch enabled when an attribute is already linked', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id, 'sync_enabled' => false]);

    $this->get(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->assertOk()
        ->assertSee(':initially-linked="true"', false);
});

it('offers Sync now on a linked code list even when auto sync on publish is off', function () {
    CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id, 'sync_enabled' => false]);

    $this->get(route('admin.masterdata.code_lists.edit', $this->list->id))
        ->assertOk()
        ->assertSee(trans('masterdata::app.code-lists.attribute-sync.sync-now'), false);
});

it('queues Sync now on a linked code list with auto sync on publish switched off', function () {
    $link = CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id, 'sync_enabled' => false]);

    $this->postJson(route('admin.masterdata.code_lists.sync', $this->list->id))->assertOk();

    Queue::assertPushed(SyncCodeListOptions::class, fn (SyncCodeListOptions $job) => $job->linkId === $link->id);
});
