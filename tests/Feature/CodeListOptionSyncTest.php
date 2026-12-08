<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\MasterDataManagement\Exceptions\CodeListSyncException;
use Webkul\MasterDataManagement\Jobs\QueueDueCodeListSyncs;
use Webkul\MasterDataManagement\Jobs\SyncCodeListOptions;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListRepository;
use Webkul\MasterDataManagement\Repositories\CodeListVersionRepository;
use Webkul\MasterDataManagement\Repositories\CodeRepository;
use Webkul\MasterDataManagement\Services\CodeListOptionSync;
use Webkul\MasterDataManagement\Services\CodeListPublisher;
use Webkul\MasterDataManagement\Services\CodeListSyncQueue;

beforeEach(function () {
    Queue::fake();

    $this->attribute = Attribute::factory()->create(['code' => $this->uniqueCode('brand'), 'type' => 'select']);

    DB::table('attribute_options')->where('attribute_id', $this->attribute->id)->delete();

    $this->list = app(CodeListRepository::class)->createWithDraft(['code' => $this->uniqueCode('brand'), 'en_US' => ['name' => 'Brand']]);

    $this->link = CodeListAttributeLink::create(['code_list_id' => $this->list->id, 'attribute_id' => $this->attribute->id]);

    $this->publish = function (array $codes) {
        $draft = $this->list->versions()->where('status', 'draft')->first() ?? app(CodeListRepository::class)->createDraftFrom($this->list);

        $draft->codes()->delete();

        foreach ($codes as $code => $spec) {
            app(CodeRepository::class)->create([
                'version_id' => $draft->id,
                'code'       => $code,
                'sort'       => $spec['sort'] ?? 0,
                'is_active'  => $spec['active'] ?? true,
                'en_US'      => ['label' => $spec['en'] ?? null],
                'de_DE'      => ['label' => $spec['de'] ?? null],
            ]);
        }

        app(CodeListPublisher::class)->publish($draft);
    };

    $this->optionRows = fn () => DB::table('attribute_options')->where('attribute_id', $this->attribute->id)->orderBy('code')->get();

    $this->labelOf = fn (string $code, string $locale) => DB::table('attribute_option_translations')
        ->join('attribute_options', 'attribute_options.id', '=', 'attribute_option_translations.attribute_option_id')
        ->where('attribute_options.attribute_id', $this->attribute->id)
        ->where('attribute_options.code', $code)
        ->where('attribute_option_translations.locale', $locale)
        ->value('label');
});

it('creates an attribute option with its labels for every active code of the effective version', function () {
    ($this->publish)(['acme' => ['en' => 'Acme', 'de' => 'Acme DE', 'sort' => 2], 'zeta' => ['en' => 'Zeta', 'sort' => 1], 'off' => ['en' => 'Off', 'active' => false]]);

    $result = app(CodeListOptionSync::class)->sync($this->link);

    expect(($this->optionRows)()->pluck('code')->all())->toBe(['acme', 'zeta'])
        ->and(($this->optionRows)()->firstWhere('code', 'acme')->sort_order)->toBe(2)
        ->and(($this->labelOf)('acme', 'en_US'))->toBe('Acme')
        ->and(($this->labelOf)('acme', 'de_DE'))->toBe('Acme DE')
        ->and(($this->labelOf)('zeta', 'de_DE'))->toBeNull()
        ->and($result->created)->toBe(2)
        ->and($result->retired)->toBe(0);
});

it('overwrites the labels and sort of an option that already exists with the same code', function () {
    DB::table('attribute_options')->insert(['attribute_id' => $this->attribute->id, 'code' => 'acme', 'sort_order' => 9]);

    ($this->publish)(['acme' => ['en' => 'Acme', 'sort' => 1]]);

    app(CodeListOptionSync::class)->sync($this->link);

    expect(($this->optionRows)())->toHaveCount(1)
        ->and(($this->optionRows)()->first()->sort_order)->toBe(1)
        ->and(($this->labelOf)('acme', 'en_US'))->toBe('Acme');
});

it('changes nothing on a second run of the same version', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);

    app(CodeListOptionSync::class)->sync($this->link);
    $second = app(CodeListOptionSync::class)->sync($this->link);

    expect(($this->optionRows)())->toHaveCount(1)
        ->and(DB::table('attribute_option_translations')->whereIn('attribute_option_id', ($this->optionRows)()->pluck('id'))->count())->toBe(1)
        ->and($second->created)->toBe(0)
        ->and($second->retired)->toBe(0);
});

it('updates the label when a later version changes it', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    app(CodeListOptionSync::class)->sync($this->link);

    ($this->publish)(['acme' => ['en' => 'Acme Corp']]);
    app(CodeListOptionSync::class)->sync($this->link);

    expect(($this->optionRows)())->toHaveCount(1)
        ->and(($this->labelOf)('acme', 'en_US'))->toBe('Acme Corp');
});

it('keeps the option of a code that left the list and counts it as retired', function () {
    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);

    ($this->publish)(['acme' => ['en' => 'Acme']]);
    $result = app(CodeListOptionSync::class)->sync($this->link);

    expect(($this->optionRows)()->pluck('code')->all())->toBe(['acme', 'zeta'])
        ->and($result->retired)->toBe(1)
        ->and(DB::table('mdm_code_list_option_states')->where('attribute_id', $this->attribute->id)->where('code', 'zeta')->value('retired_at'))->not->toBeNull();
});

it('clears the retired mark when the code comes back', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    app(CodeListOptionSync::class)->sync($this->link);
    ($this->publish)(['zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);

    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);
    $result = app(CodeListOptionSync::class)->sync($this->link);

    expect($result->retired)->toBe(0)
        ->and(DB::table('mdm_code_list_option_states')->where('attribute_id', $this->attribute->id)->whereNotNull('retired_at')->count())->toBe(0);
});

it('refuses to sync a list that has no published version', function () {
    app(CodeListOptionSync::class)->sync($this->link);
})->throws(CodeListSyncException::class);

it('refuses to sync into an attribute that is not a select or multiselect', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);

    $this->link->attribute->update(['type' => 'text']);

    app(CodeListOptionSync::class)->sync($this->link->refresh());
})->throws(CodeListSyncException::class);

it('queues the option sync and marks the link queued when a linked code list is published', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);

    Queue::assertPushed(SyncCodeListOptions::class, fn (SyncCodeListOptions $job) => $job->linkId === $this->link->id);

    expect($this->link->refresh()->status)->toBe(CodeListAttributeLink::STATUS_QUEUED);
});

it('does not queue a sync for a code list with sync switched off', function () {
    $this->link->update(['sync_enabled' => false]);

    ($this->publish)(['acme' => ['en' => 'Acme']]);

    Queue::assertNotPushed(SyncCodeListOptions::class);
});

it('records the counts and the time on the link when the sync job succeeds', function () {
    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);

    (new SyncCodeListOptions($this->link->id))->handle(app(CodeListOptionSync::class));

    $link = $this->link->refresh();

    expect($link->status)->toBe(CodeListAttributeLink::STATUS_SYNCED)
        ->and($link->option_count)->toBe(2)
        ->and($link->last_synced_at)->not->toBeNull()
        ->and($link->last_error)->toBeNull();
});

it('records the reason on the link when the sync job fails', function () {
    (new SyncCodeListOptions($this->link->id))->handle(app(CodeListOptionSync::class));

    $link = $this->link->refresh();

    expect($link->status)->toBe(CodeListAttributeLink::STATUS_FAILED)
        ->and($link->last_error)->toBe(trans('masterdata::app.code-lists.attribute-sync.errors.no-version'));
});

it('queues a sync when a version published ahead of time has come into effect since the last sync', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    (new SyncCodeListOptions($this->link->id))->handle(app(CodeListOptionSync::class));

    $future = app(CodeListRepository::class)->createDraftFrom($this->list);
    $future->update(['effective_from' => now()->addDays(3)->toDateString()]);
    app(CodeListPublisher::class)->publish($future);

    Queue::fake();

    (new QueueDueCodeListSyncs)->handle(app(CodeListSyncQueue::class), app(CodeListVersionRepository::class));
    Queue::assertNotPushed(SyncCodeListOptions::class);

    $this->travel(4)->days();

    (new QueueDueCodeListSyncs)->handle(app(CodeListSyncQueue::class), app(CodeListVersionRepository::class));
    Queue::assertPushed(SyncCodeListOptions::class);
});

it('keeps retired codes out of the option picker but still resolves one a product already holds', function () {
    $this->loginAsAdmin();

    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    app(CodeListOptionSync::class)->sync($this->link);

    $zetaId = ($this->optionRows)()->firstWhere('code', 'zeta')->id;

    $picker = fn (array $extra = []) => collect($this->getJson(route('admin.catalog.options.fetch-all', ['entityName' => 'attribute', 'attributeId' => $this->attribute->id] + $extra))->assertOk()->json('options'))->pluck('code')->all();

    expect($picker())->toBe(['acme'])
        ->and($picker(['query' => 'zeta']))->toBe([])
        ->and($picker(['identifiers' => ['columnName' => 'id', 'values' => [$zetaId]]]))->toBe(['zeta'])
        ->and(DB::table('attribute_options')->where('attribute_id', $this->attribute->id)->count())->toBe(2);
});

it('offers a retired code again once it is back in the list', function () {
    $this->loginAsAdmin();

    ($this->publish)(['zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    app(CodeListOptionSync::class)->sync($this->link);
    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);

    $codes = collect($this->getJson(route('admin.catalog.options.fetch-all', ['entityName' => 'attribute', 'attributeId' => $this->attribute->id]))->json('options'))->pluck('code')->all();

    expect($codes)->toContain('acme', 'zeta');
});

it('does not hide retired options outside the option picker', function () {
    ($this->publish)(['acme' => ['en' => 'Acme'], 'zeta' => ['en' => 'Zeta']]);
    app(CodeListOptionSync::class)->sync($this->link);
    ($this->publish)(['acme' => ['en' => 'Acme']]);
    app(CodeListOptionSync::class)->sync($this->link);

    expect(AttributeOption::query()->where('attribute_id', $this->attribute->id)->pluck('code')->sort()->values()->all())->toBe(['acme', 'zeta']);
});

it('does not queue a sync when a linked code list is published while PIM is switched off', function () {
    $this->setPlatformModules('mdm');

    ($this->publish)(['acme' => ['en' => 'Acme']]);

    Queue::assertNotPushed(SyncCodeListOptions::class);
});

it('syncs a linked attribute when the job is queued by hand even though auto sync on publish is off', function () {
    ($this->publish)(['acme' => ['en' => 'Acme']]);

    $this->link->update(['sync_enabled' => false]);

    (new SyncCodeListOptions($this->link->id))->handle(app(CodeListOptionSync::class));

    expect($this->link->refresh()->status)->toBe(CodeListAttributeLink::STATUS_SYNCED);
});
