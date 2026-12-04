<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\MasterDataManagement\Jobs\ImportModelBundle;

/**
 * Keeps uploaded model bundles and their error reports on the private disk until the import job is done with them.
 * File names start with the uploader's id, so a report can be handed back to its uploader only.
 */
class ModelImportStore
{
    public const int TTL_SECONDS = 86400;

    /**
     * Store the upload and return its path.
     */
    public function store(UploadedFile $file, int $adminId): string
    {
        $this->purgeStale();

        return (string) $file->storeAs(ImportModelBundle::DIRECTORY, $adminId.'-'.Str::uuid().'.json', 'private');
    }

    /**
     * The path of the uploader's error report, or null when it is not theirs or has expired.
     */
    public function reportPath(string $report, int $adminId): ?string
    {
        if (! str_starts_with($report, $adminId.'-')) {
            return null;
        }

        $path = ImportModelBundle::DIRECTORY.'/'.$report.'.errors.txt';

        return Storage::disk('private')->exists($path) ? $path : null;
    }

    /**
     * Remove uploads and reports nobody collected within a day, such as bundles uploaded while no queue worker ran.
     */
    protected function purgeStale(): void
    {
        $disk = Storage::disk('private');

        $limit = Date::now()->getTimestamp() - self::TTL_SECONDS;

        foreach ($disk->files(ImportModelBundle::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
            }
        }
    }
}
