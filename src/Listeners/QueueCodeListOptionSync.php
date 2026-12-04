<?php

namespace Webkul\MasterDataManagement\Listeners;

use Webkul\MasterDataManagement\Events\CodeListPublished;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Services\CodeListSyncQueue;

class QueueCodeListOptionSync
{
    public function __construct(protected CodeListSyncQueue $queue) {}

    /**
     * Queue the option sync of the attribute linked to the published code list.
     */
    public function handle(CodeListPublished $event): void
    {
        $link = CodeListAttributeLink::query()
            ->where('code_list_id', $event->version->code_list_id)
            ->where('sync_enabled', true)
            ->first();

        if ($link !== null) {
            $this->queue->queue($link);
        }
    }
}
