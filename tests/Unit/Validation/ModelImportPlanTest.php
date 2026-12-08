<?php

use Webkul\MasterDataManagement\Services\ModelTransfer\ModelImportPlan;

it('plans one validation batch and one batch per chunk of each kind of definition', function () {
    config(['masterdata.model_transfer.chunk_size' => 100]);

    $bundle = [
        'code_lists'     => array_fill(0, 12, []),
        'entity_types'   => array_fill(0, 205, []),
        'relation_types' => array_fill(0, 100, []),
    ];

    expect(ModelImportPlan::of($bundle, false))->toBe(['validate' => 1, 'code_lists' => 3, 'entity_types' => 3, 'relation_types' => 1])
        ->and(ModelImportPlan::of($bundle, true))->toBe(['validate' => 1, 'code_lists' => 3, 'entity_types' => 3, 'relation_types' => 1, 'publish' => 3]);
});

it('plans a publish batch for code lists alone and none for an empty bundle', function () {
    expect(ModelImportPlan::of(['code_lists' => [[]]], true))->toBe(['validate' => 1, 'code_lists' => 1, 'publish' => 1])
        ->and(ModelImportPlan::of([], true))->toBe(['validate' => 1]);
});

it('reads the chunk size from the config and never goes below one', function (mixed $configured, int $expected) {
    config(['masterdata.model_transfer.chunk_size' => $configured]);

    expect(ModelImportPlan::chunkSize())->toBe($expected);
})->with([
    'configured' => [25, 25],
    'zero'       => [0, 1],
    'missing'    => [null, 100],
]);
