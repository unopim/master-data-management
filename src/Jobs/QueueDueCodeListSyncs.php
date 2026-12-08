<?php

namespace Webkul\MasterDataManagement\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListVersionRepository;
use Webkul\MasterDataManagement\Services\CodeListSyncQueue;

/**
 * Queues the sync of every enabled link whose code list got a version in effect since the link last synced, which is
 * how a version published with a future effective date reaches the attribute on that day. There is one link per
 * code list, so one lookup per link stays small.
 */
class QueueDueCodeListSyncs implements ShouldQueue
{
    use Queueable;

    public function handle(CodeListSyncQueue $queue, CodeListVersionRepository $versions): void
    {
        $now = now();

        CodeListAttributeLink::query()
            ->where('sync_enabled', true)
            ->whereNotNull('last_synced_at')
            ->lazyById()
            ->each(function (CodeListAttributeLink $link) use ($queue, $versions, $now): void {
                $effective = $versions->effectiveOn((int) $link->code_list_id, $now);

                if ($effective?->effective_from !== null && $effective->effective_from->toDateString() > $link->last_synced_at->toDateString()) {
                    $queue->queue($link);
                }
            });
    }
}
