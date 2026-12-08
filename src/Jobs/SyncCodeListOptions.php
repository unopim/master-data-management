<?php

namespace Webkul\MasterDataManagement\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\MasterDataManagement\Exceptions\CodeListSyncException;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Services\CodeListOptionSync;

/**
 * Writes the codes of a linked code list into the options of its attribute and records how it went on the link.
 */
class SyncCodeListOptions implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 3600;

    public function __construct(public int $linkId) {}

    public function uniqueId(): string
    {
        return (string) $this->linkId;
    }

    public function handle(CodeListOptionSync $sync): void
    {
        $link = CodeListAttributeLink::query()->find($this->linkId);

        if ($link === null) {
            return;
        }

        try {
            $result = $sync->sync($link);
        } catch (CodeListSyncException $exception) {
            $this->markLinkFailed($link, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            Log::error('Code list option sync failed.', ['link_id' => $link->id, 'exception' => $exception]);

            $this->markLinkFailed($link, trans('masterdata::app.code-lists.attribute-sync.errors.unexpected'));

            return;
        }

        $link->forceFill([
            'status'         => CodeListAttributeLink::STATUS_SYNCED,
            'last_synced_at' => now(),
            'last_error'     => null,
            'option_count'   => $result->total,
            'retired_count'  => $result->retired,
        ])->save();
    }

    protected function markLinkFailed(CodeListAttributeLink $link, string $message): void
    {
        $link->forceFill([
            'status'         => CodeListAttributeLink::STATUS_FAILED,
            'last_synced_at' => now(),
            'last_error'     => mb_substr($message, 0, 500),
        ])->save();
    }
}
