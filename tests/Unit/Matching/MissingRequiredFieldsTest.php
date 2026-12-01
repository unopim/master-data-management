<?php

use Webkul\MasterDataManagement\Matching\MissingRequiredFields;

function requiredControl(string $code, string $control = 'text', bool $required = true, ?string $locale = null): array
{
    return [
        'code'     => $code,
        'label'    => ucfirst($code),
        'locale'   => $locale,
        'name'     => $locale === null ? 'values[common]['.$code.']' : 'values[locale_specific]['.$locale.']['.$code.']',
        'control'  => $control,
        'required' => $required,
    ];
}

it('lists a required field the row does not supply as editable', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('title')]]];

    $result = (new MissingRequiredFields)->partition($groups, []);

    expect(array_column($result['editable'], 'code'))->toBe(['title'])
        ->and($result['blocked'])->toBe([]);
});

it('skips a required field the row already supplies', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('title')]]];

    $result = (new MissingRequiredFields)->partition($groups, ['common' => ['title' => 'Plant']]);

    expect($result['editable'])->toBe([])
        ->and($result['blocked'])->toBe([]);
});

it('treats empty strings, empty lists and blank measurements as missing', function () {
    $groups = [['group' => null, 'fields' => [
        requiredControl('title'),
        requiredControl('colors', 'multiselect'),
        requiredControl('weight', 'measurement'),
    ]]];

    $result = (new MissingRequiredFields)->partition($groups, ['common' => [
        'title'  => '',
        'colors' => [],
        'weight' => ['value' => '', 'unit' => ''],
    ]]);

    expect(array_column($result['editable'], 'code'))->toBe(['title', 'colors', 'weight']);
});

it('keeps a false boolean as a supplied value', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('active', 'switch')]]];

    $result = (new MissingRequiredFields)->partition($groups, ['common' => ['active' => false]]);

    expect($result['editable'])->toBe([]);
});

it('ignores optional fields', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('note', 'text', false)]]];

    $result = (new MissingRequiredFields)->partition($groups, []);

    expect($result['editable'])->toBe([])
        ->and($result['blocked'])->toBe([]);
});

it('looks a per-locale field up in its own locale', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('name', 'text', true, 'en_US')]]];

    $missing = (new MissingRequiredFields)->partition($groups, ['locale_specific' => ['de_DE' => ['name' => 'Werk']]]);
    $supplied = (new MissingRequiredFields)->partition($groups, ['locale_specific' => ['en_US' => ['name' => 'Plant']]]);

    expect(array_column($missing['editable'], 'code'))->toBe(['name'])
        ->and($supplied['editable'])->toBe([]);
});

it('blocks a missing required reference field and a field with no control', function () {
    $groups = [['group' => null, 'fields' => [
        requiredControl('owner', 'reference'),
        requiredControl('legacy', 'none'),
        requiredControl('title'),
    ]]];

    $groups[0]['fields'][1]['control'] = null;

    $result = (new MissingRequiredFields)->partition($groups, []);

    expect($result['blocked'])->toBe(['Owner', 'Legacy'])
        ->and(array_column($result['editable'], 'code'))->toBe(['title']);
});

it('does not block a reference field the row already supplies', function () {
    $groups = [['group' => null, 'fields' => [requiredControl('owner', 'reference')]]];

    $result = (new MissingRequiredFields)->partition($groups, ['common' => ['owner' => 'abc']]);

    expect($result['blocked'])->toBe([]);
});

it('lets the row value win over a submitted value and drops blanks', function () {
    $merged = (new MissingRequiredFields)->merge(
        ['common' => ['name' => 'From Row', 'empty' => '']],
        ['common' => ['name' => 'Typed', 'title' => 'Typed Title', 'blank' => ''], 'locale_specific' => ['en_US' => ['name' => []]]],
    );

    expect($merged)->toEqual(['common' => ['title' => 'Typed Title', 'name' => 'From Row']]);
});
