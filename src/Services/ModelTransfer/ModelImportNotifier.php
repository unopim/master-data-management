<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

use Webkul\Notification\Events\NotificationEvent;

/**
 * Tells the admin who uploaded a model bundle how its background import went, as an in-app notification.
 */
class ModelImportNotifier
{
    public const string TYPE = 'masterdata_model_import';

    /**
     * @param  array{created: int, updated: int, published: int}  $totals
     */
    public function finished(int $adminId, int $trackId, array $totals): void
    {
        $this->send(
            $adminId,
            'admin.settings.data_transfer.tracker.view',
            ['batch_id' => $trackId],
            trans('masterdata::app.model-transfer.notification.finished.title'),
            trans('masterdata::app.model-transfer.notification.finished.description', $totals),
        );
    }

    /**
     * @param  list<string>  $firstErrors
     */
    public function refused(int $adminId, array $firstErrors, int $total, string $report): void
    {
        $description = trans('masterdata::app.model-transfer.notification.refused.description', ['count' => $total])
            .' '.implode(' ', $firstErrors)
            .' '.trans('masterdata::app.model-transfer.notification.refused.report');

        $this->send(
            $adminId,
            'admin.masterdata.model_transfer.report',
            ['report' => $report],
            trans('masterdata::app.model-transfer.notification.refused.title'),
            $description,
        );
    }

    public function failed(int $adminId, int $trackId, string $description): void
    {
        $this->send(
            $adminId,
            'admin.settings.data_transfer.tracker.view',
            ['batch_id' => $trackId],
            trans('masterdata::app.model-transfer.notification.failed.title'),
            $description,
        );
    }

    /**
     * @param  array<string, mixed>  $routeParams
     */
    protected function send(int $adminId, string $route, array $routeParams, string $title, string $description): void
    {
        if (! config('notifications.enabled', true)) {
            return;
        }

        event(new NotificationEvent([
            'type'         => self::TYPE,
            'route'        => $route,
            'route_params' => $routeParams,
            'title'        => $title,
            'description'  => $description,
            'context'      => [],
            'user_ids'     => [$adminId],
        ]));
    }
}
