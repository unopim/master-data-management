<?php

use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;

it('names the form label in the error of a bad validation bound', function (string $bound, string $value, string $label) {
    $this->loginAsAdmin();

    $type = app(EntityTypeRepository::class)->create(['code' => $this->uniqueCode('pump')]);

    $message = $this->postJson(route('admin.masterdata.fields.store', $type->id), [
        'code'       => 'note',
        'type'       => 'text',
        'label'      => ['en_US' => 'Note'],
        'validation' => [$bound => $value],
    ])
        ->assertUnprocessable()
        ->json('errors')['validation.'.$bound][0];

    expect($message)->toContain(trans('masterdata::app.fields.form.'.$label))->not->toContain('validation.');
})->with([
    'minimum'        => ['min', 'abc', 'validation-min'],
    'maximum'        => ['max', 'abc', 'validation-max'],
    'maximum length' => ['max_length', '0', 'validation-max-length'],
]);
