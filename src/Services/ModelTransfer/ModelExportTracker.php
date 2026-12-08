<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Illuminate\Support\Facades\Event;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Helpers\AbstractJob;
use Webkul\DataTransfer\Repositories\JobInstancesRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\DataTransfer\Services\JobLogger;

/**
 * Records a background model export in the Data Transfer tracker. The job is a system job, so it gets no screen
 * under Data Transfer exports and core never serves its file; the row's copy of the job reads as an export, so core
 * words its completion notification like any other export.
 */
class ModelExportTracker
{
    public const string JOB_CODE = 'masterdata_model_export';

    public function __construct(
        protected JobInstancesRepository $jobInstancesRepository,
        protected JobTrackRepository $jobTrackRepository,
        protected ModelExportStore $store,
    ) {}

    /**
     * Add a pending tracker row for the export of the given name.
     */
    public function open(int $adminId, string $export): JobTrack
    {
        $instance = $this->jobInstancesRepository->findOneByField('code', self::JOB_CODE) ?? $this->jobInstancesRepository->create([
            'type'                  => 'system',
            'action'                => 'fetch',
            'code'                  => self::JOB_CODE,
            'entity_type'           => ModelImportTracker::ENTITY_TYPE,
            'validation_strategy'   => 'stop-on-errors',
            'allowed_errors'        => 0,
            'field_separator'       => ',',
            'file_path'             => '',
            'images_directory_path' => '',
            'filters'               => '',
        ]);

        return $this->jobTrackRepository->create([
            'state'               => AbstractJob::STATE_PENDING,
            'type'                => $instance->type,
            'action'              => $instance->action,
            'validation_strategy' => $instance->validation_strategy,
            'allowed_errors'      => $instance->allowed_errors,
            'field_separator'     => $instance->field_separator,
            'file_path'           => $instance->file_path,
            'meta'                => ['type' => 'export', 'export' => $export] + $instance->toArray(),
            'job_instances_id'    => $instance->id,
            'user_id'             => $adminId,
        ]);
    }

    public function start(int $trackId): void
    {
        $this->jobTrackRepository->update(['state' => AbstractJob::STATE_PROCESSING, 'started_at' => now(), 'summary' => []], $trackId);

        JobLogger::make($trackId)->info(trans('data_transfer::app.job.started'));
    }

    /**
     * Complete the row and announce it the way core announces a finished export.
     */
    public function complete(int $trackId, int $definitions): void
    {
        $track = $this->jobTrackRepository->update([
            'state'                => AbstractJob::STATE_COMPLETED,
            'processed_rows_count' => $definitions,
            'completed_at'         => now(),
        ], $trackId);

        JobLogger::make($trackId)->info(trans('data_transfer::app.job.completed'));

        Event::dispatch('data_transfer.export.completed', $track);
    }

    public function fail(int $trackId, string $error): void
    {
        $this->jobTrackRepository->update([
            'state'        => AbstractJob::STATE_FAILED,
            'errors'       => [$error],
            'errors_count' => 1,
            'completed_at' => now(),
        ], $trackId);

        JobLogger::make($trackId, 'error')->error($error);
    }

    /**
     * The export the tracker page of this row may offer for download: a model export of this admin whose file, once
     * the job has completed, is still kept.
     */
    public function downloadableExport(int $trackId, int $adminId): ?string
    {
        $track = $this->jobTrackRepository->find($trackId);

        $export = $track?->meta['export'] ?? null;

        if (($track?->meta['code'] ?? null) !== self::JOB_CODE || ! is_string($export) || (int) $track->user_id !== $adminId) {
            return null;
        }

        if ($track->state === AbstractJob::STATE_COMPLETED && $this->store->downloadPath($export, $adminId) === null) {
            return null;
        }

        return $export;
    }
}
