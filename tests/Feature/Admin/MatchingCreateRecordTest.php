<?php

use Webkul\MasterDataManagement\Enums\MatchCandidateStatus;
use Webkul\MasterDataManagement\Enums\RecordAction;
use Webkul\MasterDataManagement\Enums\XrefStatus;
use Webkul\MasterDataManagement\Matching\MatchInbox;
use Webkul\MasterDataManagement\Models\ChangeRequest;
use Webkul\MasterDataManagement\Models\MatchCandidate;
use Webkul\MasterDataManagement\Models\Record;
use Webkul\MasterDataManagement\Models\Xref;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\RoleEntityPermissionRepository;
use Webkul\MasterDataManagement\Repositories\SourceSystemRepository;
use Webkul\MasterDataManagement\Security\EntityTypePermissions;
use Webkul\MasterDataManagement\Services\FieldService;
use Webkul\User\Models\Admin;

beforeEach(function () {
    $this->system = app(SourceSystemRepository::class)->create(['code' => $this->uniqueCode('erp'), 'name' => 'ERP', 'type' => 'erp']);

    $this->makeType = function (array $attributes = []) {
        $type = app(EntityTypeRepository::class)->create($attributes + ['code' => $this->uniqueCode('plant'), 'status' => 'active']);

        app(FieldService::class)->create($type, ['code' => 'title', 'type' => 'text', 'is_required' => true, 'en_US' => ['label' => 'Title']]);

        return $type;
    };

    $this->submitRow = fn ($type, array $payload = []) => app(MatchInbox::class)->submit(
        $this->system,
        $type,
        'EXT-'.strtoupper(substr(md5(uniqid('', true)), 0, 6)),
        $payload + ['code' => $this->uniqueCode('wsl'), 'label' => 'Wislana Plant'],
        Admin::factory()->create(),
    );
});

it('shows an input for a required field the row does not supply', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->get(route('admin.masterdata.matching.show', $candidate->id))
        ->assertOk()
        ->assertSee(trans('masterdata::app.matching.show.missing-title'))
        ->assertSee('values[common][title]', false);
});

it('hides the missing fields section when the row supplies every required value', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)(), ['values' => ['common' => ['title' => 'Wislana']]]);

    $this->get(route('admin.masterdata.matching.show', $candidate->id))
        ->assertOk()
        ->assertDontSee(trans('masterdata::app.matching.show.missing-title'))
        ->assertDontSee('values[common][title]', false);
});

it('creates the record from the typed required value and links the external id', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'label'  => 'Wislana Plant',
        'values' => ['common' => ['title' => 'Wislana']],
    ])->assertOk()->assertJsonStructure(['redirect_url', 'message']);

    $record = Record::query()->findOrFail($candidate->fresh()->matched_record_id);

    expect($record->values['common']['title'])->toBe('Wislana')
        ->and($candidate->fresh()->status)->toBe(MatchCandidateStatus::Created)
        ->and(Xref::query()->where('record_id', $record->id)->where('external_id', $candidate->external_id)->value('status'))->toBe(XrefStatus::Active);
});

it('keeps the row value over a typed value for the same field', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)(), ['values' => ['common' => ['title' => 'From Row']]]);

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['common' => ['title' => 'Typed']],
    ])->assertOk();

    expect(Record::query()->findOrFail($candidate->fresh()->matched_record_id)->values['common']['title'])->toBe('From Row');
});

it('refuses to create the record without the required value and leaves the row pending', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['values.common.title']);

    expect($candidate->fresh()->status)->toBe(MatchCandidateStatus::Pending)
        ->and(Record::query()->where('entity_type_id', $candidate->entity_type_id)->exists())->toBeFalse();
});

it('treats an empty typed value as missing', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['common' => ['title' => '']],
    ])->assertUnprocessable();

    expect($candidate->fresh()->status)->toBe(MatchCandidateStatus::Pending);
});

it('rejects value keys outside the common and locale specific groups', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['other' => ['title' => 'x']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['values']);
});

it('rejects a typed value for a field the entity type does not have', function () {
    $this->loginWithPermissions('all');

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['common' => ['title' => 'Wislana', 'ghost' => 'x']],
    ])->assertUnprocessable();

    expect(Record::query()->where('entity_type_id', $candidate->entity_type_id)->exists())->toBeFalse();
});

it('keeps the row pending when the entity type holds the create for approval', function () {
    $steward = $this->loginWithPermissions('custom', ['dashboard', 'masterdata', 'masterdata.matching', 'masterdata.matching.edit', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.create', 'masterdata.records.edit']);

    $type = ($this->makeType)(['approval_required' => true]);

    app(RoleEntityPermissionRepository::class)->syncForEntityType($type->id, [
        $steward->role_id => [RecordAction::View->value, RecordAction::Create->value, RecordAction::Edit->value],
    ]);
    app(EntityTypePermissions::class)->flush();

    $candidate = ($this->submitRow)($type);

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['common' => ['title' => 'Wislana']],
    ]);

    expect($candidate->fresh()->status)->toBe(MatchCandidateStatus::Pending)
        ->and(Record::query()->where('entity_type_id', $candidate->entity_type_id)->exists())->toBeFalse()
        ->and(ChangeRequest::query()->where('entity_type_id', $candidate->entity_type_id)->where('operation', 'create')->exists())->toBeTrue();
});

it('disables the create button and names the field when a required reference field is missing', function () {
    $this->loginWithPermissions('all');

    $type = ($this->makeType)();
    $target = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('owner'), 'status' => 'active']);

    app(FieldService::class)->create($type, [
        'code'                => 'owner',
        'type'                => 'reference',
        'is_required'         => true,
        'target_entity_type'  => $target->code,
        'en_US'               => ['label' => 'Owner'],
    ]);

    $candidate = ($this->submitRow)($type, ['values' => ['common' => ['title' => 'Wislana']]]);

    $this->get(route('admin.masterdata.matching.show', $candidate->id))
        ->assertOk()
        ->assertSee(trans('masterdata::app.matching.show.blocked-info', ['fields' => 'Owner']))
        ->assertSee('data-create-blocked', false);
});

it('turns a guest away from creating a record from a row', function () {
    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [])
        ->assertRedirect();

    expect(Record::query()->where('entity_type_id', $candidate->entity_type_id)->exists())->toBeFalse();
});

it('forbids a role without matching edit permission from creating a record from a row', function () {
    $this->loginWithPermissions('custom', ['dashboard']);

    $candidate = ($this->submitRow)(($this->makeType)());

    $this->postJson(route('admin.masterdata.matching.create_record', $candidate->id), [
        'values' => ['common' => ['title' => 'Wislana']],
    ])->assertForbidden();

    expect(MatchCandidate::query()->whereKey($candidate->id)->value('status'))->toBe(MatchCandidateStatus::Pending);
});
