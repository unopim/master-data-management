<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps exported model bundles on the private disk for a day. An export is named after the admin who asked for it,
 * so it can be handed back to that admin only.
 */
class ModelExportStore
{
    public const string DIRECTORY = 'masterdata/model-exports';

    public const int TTL_SECONDS = 86400;

    /**
     * A new export name for the admin; exports nobody needs any more are removed first.
     */
    public function reserve(int $adminId): string
    {
        $this->purgeStale();

        return $adminId.'-'.Str::uuid();
    }

    /**
     * @param  resource  $stream
     */
    public function put(string $export, $stream): void
    {
        if (! Storage::disk('private')->writeStream($this->path($export), $stream)) {
            throw new RuntimeException('The model export could not be stored.');
        }
    }

    /**
     * The path of the admin's export, or null when it is not theirs or has expired.
     */
    public function downloadPath(string $export, int $adminId): ?string
    {
        if (! str_starts_with($export, $adminId.'-')) {
            return null;
        }

        $path = $this->path($export);

        return Storage::disk('private')->exists($path) ? $path : null;
    }

    public function delete(string $export): void
    {
        Storage::disk('private')->delete($this->path($export));
    }

    protected function path(string $export): string
    {
        return self::DIRECTORY.'/'.$export.'.json';
    }

    protected function purgeStale(): void
    {
        $disk = Storage::disk('private');

        $limit = Date::now()->getTimestamp() - self::TTL_SECONDS;

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
            }
        }
    }
}
