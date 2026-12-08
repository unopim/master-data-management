<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Webkul\DataTransfer\Helpers\AbstractJob;
use Webkul\Notification\Events\NotificationEvent;

/**
 * Tells the admin that a model export failed, worded like core's data transfer notifications. Core announces a
 * finished export itself but not a failed one.
 */
class ModelExportNotifier
{
    public function failed(int $adminId, int $trackId): void
    {
        if (! config('notifications.enabled', true)) {
            return;
        }

        event(new NotificationEvent([
            'type'         => 'export',
            'route'        => 'admin.settings.data_transfer.tracker.view',
            'route_params' => ['batch_id' => $trackId],
            'title'        => sprintf('Export #%d', $trackId),
            'description'  => sprintf('Export "%s" %s', ModelExportTracker::JOB_CODE, AbstractJob::STATE_FAILED),
            'context'      => [],
            'user_ids'     => [$adminId],
        ]));
    }
}
