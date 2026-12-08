<?php

use Illuminate\Validation\ValidationException;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleExporter;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleValidator;

it('accepts a bundle of the supported version within every size cap', function () {
    app(ModelBundleValidator::class)->precheck(['format_version' => ModelBundleExporter::FORMAT_VERSION, 'entity_types' => [['code' => 'a']]]);

    expect(true)->toBeTrue();
});

it('refuses a bundle by its first broken cap or version without checking its definitions', function (array $bundle) {
    expect(fn () => app(ModelBundleValidator::class)->precheck($bundle + ['format_version' => ModelBundleExporter::FORMAT_VERSION]))
        ->toThrow(ValidationException::class);
})->with([
    'unsupported version'       => [['format_version' => 99]],
    'too many entity types'     => [['entity_types' => array_fill(0, ModelBundleValidator::MAX_ENTITY_TYPES + 1, [])]],
    'too many code lists'       => [['code_lists' => array_fill(0, ModelBundleValidator::MAX_CODE_LISTS + 1, [])]],
    'too many relation types'   => [['relation_types' => array_fill(0, ModelBundleValidator::MAX_RELATION_TYPES + 1, [])]],
    'too many codes in a list'  => [['code_lists' => [['codes' => array_fill(0, ModelBundleValidator::MAX_CODES + 1, [])]]]],
    'too many fields in a type' => [['entity_types' => [['fields' => array_fill(0, ModelBundleValidator::MAX_FIELDS + 1, [])]]]],
]);

it('names the broken part of the bundle in the error', function (array $bundle, string $key) {
    try {
        app(ModelBundleValidator::class)->precheck($bundle + ['format_version' => ModelBundleExporter::FORMAT_VERSION]);
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe([$key]);

        return;
    }

    $this->fail('The precheck accepted a broken bundle.');
})->with([
    'version'         => [['format_version' => 99], 'format_version'],
    'entity types'    => [['entity_types' => array_fill(0, ModelBundleValidator::MAX_ENTITY_TYPES + 1, [])], 'entity_types'],
    'codes of a list' => [['code_lists' => [['codes' => array_fill(0, ModelBundleValidator::MAX_CODES + 1, [])]]], 'code_lists.0.codes'],
]);
