<?php

namespace Webkul\MasterDataManagement\Services;

use Webkul\Core\Platform\ModuleGate;
use Webkul\MasterDataManagement\Jobs\SyncCodeListOptions;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Support\Platform;

class CodeListSyncQueue
{
    public function __construct(protected ModuleGate $moduleGate) {}

    /**
     * Mark the link as queued and queue its option sync. Attributes only exist while PIM is on, so nothing is queued without it.
     */
    public function queue(CodeListAttributeLink $link): void
    {
        if (! $this->moduleGate->enabled(Platform::PIM)) {
            return;
        }

        $link->forceFill(['status' => CodeListAttributeLink::STATUS_QUEUED, 'last_error' => null])->save();

        SyncCodeListOptions::dispatch($link->id);
    }
}
