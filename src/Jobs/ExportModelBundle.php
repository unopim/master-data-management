<?php

namespace Webkul\MasterDataManagement\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleExporter;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportNotifier;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportStore;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportTracker;
use Webkul\User\Models\Admin;

/**
 * Writes the model bundle to the private disk in the background and follows it in the job tracker. A late redelivery
 * of a job that is still running on another worker stays silent instead of reporting a failure.
 */
class ExportModelBundle implements ShouldQueue
{
    use Queueable;

    public const string LOCK_PREFIX = 'masterdata-model-export-run:';

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    /**
     * @param  list<string>  $typeCodes
     */
    public function __construct(
        public array $typeCodes,
        public int $adminId,
        public string $export,
        public int $trackId,
    ) {}

    public function handle(ModelBundleExporter $exporter, ModelExportStore $store, ModelExportTracker $tracker, ModelExportNotifier $notifier): void
    {
        $lock = Cache::lock($this->lockKey(), $this->timeout + 100);

        if (! $lock->get()) {
            return;
        }

        try {
            $tracker->start($this->trackId);

            $admin = Admin::query()->find($this->adminId);

            if (! $admin instanceof Admin || ! $this->mayExport($admin)) {
                $tracker->fail($this->trackId, trans('masterdata::app.model-transfer.notification.export-failed.denied'));

                $notifier->failed($this->adminId, $this->trackId);

                return;
            }

            $stream = tmpfile();

            if ($stream === false) {
                throw new RuntimeException('No temporary file could be opened for the model export.');
            }

            try {
                $definitions = $exporter->write($stream, $this->typeCodes);

                rewind($stream);

                $store->put($this->export, $stream);
            } finally {
                // Some disk drivers close the stream themselves.
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $tracker->complete($this->trackId, $definitions);
        } finally {
            $lock->release();
        }
    }

    /**
     * Report a crash or a timeout, unless the failure is a late redelivery of an export another worker is still running.
     */
    public function failed(Throwable $exception): void
    {
        $lock = Cache::lock($this->lockKey(), $this->timeout + 100);

        if ($exception instanceof TimeoutExceededException) {
            $lock->forceRelease();
        }

        if (! $lock->get() && $exception instanceof MaxAttemptsExceededException) {
            return;
        }

        Log::error('The model export failed.', ['export' => $this->export, 'admin_id' => $this->adminId, 'exception' => $exception]);

        try {
            resolve(ModelExportStore::class)->delete($this->export);

            resolve(ModelExportTracker::class)->fail($this->trackId, trans('masterdata::app.model-transfer.notification.export-failed.description'));

            resolve(ModelExportNotifier::class)->failed($this->adminId, $this->trackId);
        } finally {
            $lock->forceRelease();
        }
    }

    /**
     * Whether the admin still holds the export permission when the job runs, not only when it was queued.
     */
    protected function mayExport(Admin $admin): bool
    {
        return $admin->role?->permission_type === 'all' || $admin->hasPermission('masterdata.entity_types.model_export');
    }

    protected function lockKey(): string
    {
        return self::LOCK_PREFIX.$this->export;
    }
}
