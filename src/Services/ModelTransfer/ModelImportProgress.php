<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Webkul\DataTransfer\Models\JobTrackBatch;

/**
 * The tracker batches of one model import, moved along as the importer reaches each chunk.
 */
class ModelImportProgress
{
    /**
     * @param  array<string, list<int>>  $batchIds  Batch ids by phase, in chunk order.
     */
    public function __construct(protected array $batchIds) {}

    public function begin(string $phase, int $index): void
    {
        $this->update($phase, $index, ['state' => 'processing']);
    }

    /**
     * @param  array{created: int, updated: int}  $summary
     */
    public function end(string $phase, int $index, array $summary = ['created' => 0, 'updated' => 0]): void
    {
        $this->update($phase, $index, ['state' => 'processed', 'summary' => $summary]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function update(string $phase, int $index, array $attributes): void
    {
        $id = $this->batchIds[$phase][$index] ?? null;

        if ($id !== null) {
            JobTrackBatch::query()->find($id)?->update($attributes);
        }
    }
}
