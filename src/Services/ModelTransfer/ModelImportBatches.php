<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Webkul\DataTransfer\Models\JobTrackBatch;

/**
 * Creates the tracker batches of a model import and closes the ones left open when it fails.
 */
class ModelImportBatches
{
    /**
     * Add a pending batch per phase and chunk of the plan. A batch holds only its phase and position, never the bundle.
     *
     * @param  array<mixed>  $bundle
     */
    public function plan(int $trackId, array $bundle, bool $publish): ModelImportProgress
    {
        $ids = [];

        foreach (ModelImportPlan::of($bundle, $publish) as $phase => $count) {
            for ($index = 0; $index < $count; $index++) {
                $ids[$phase][$index] = JobTrackBatch::query()->create([
                    'state'        => 'pending',
                    'data'         => ['phase' => $phase, 'index' => $index],
                    'job_track_id' => $trackId,
                ])->id;
            }
        }

        return new ModelImportProgress($ids);
    }

    /**
     * Fail the batches that never finished.
     */
    public function failOpen(int $trackId): void
    {
        JobTrackBatch::query()
            ->where('job_track_id', $trackId)
            ->whereIn('state', ['pending', 'processing'])
            ->each(fn (JobTrackBatch $batch) => $batch->update(['state' => 'failed']));
    }
}
