<?php

namespace Webkul\MasterDataManagement\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\MasterDataManagement\Http\Requests\ModelExportDownloadRequest;
use Webkul\MasterDataManagement\Http\Requests\ModelExportRequest;
use Webkul\MasterDataManagement\Http\Requests\ModelImportReportRequest;
use Webkul\MasterDataManagement\Http\Requests\ModelImportRequest;
use Webkul\MasterDataManagement\Jobs\ExportModelBundle;
use Webkul\MasterDataManagement\Jobs\ImportModelBundle;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportStore;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelExportTracker;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelImportStore;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelImportTracker;

class ModelTransferController extends Controller
{
    public function __construct(
        protected ModelExportStore $exportStore,
        protected ModelExportTracker $exportTracker,
        protected ModelImportStore $store,
        protected ModelImportTracker $tracker,
    ) {}

    /**
     * Queue the export of the chosen entity types, or of the whole model; the admin is notified when the file is ready.
     */
    public function export(ModelExportRequest $request): JsonResponse
    {
        $adminId = (int) auth()->guard('admin')->id();

        $export = $this->exportStore->reserve($adminId);

        ExportModelBundle::dispatch($request->typeCodes(), $adminId, $export, $this->exportTracker->open($adminId, $export)->id);

        // No redirect: nothing on the page changed, so the admin form only shows the message.
        return new JsonResponse(['message' => trans('masterdata::app.model-transfer.export.queued')]);
    }

    /**
     * Download an exported model bundle to the admin who asked for it.
     */
    public function download(ModelExportDownloadRequest $request, string $export): Response
    {
        $path = $this->exportStore->downloadPath($export, (int) auth()->guard('admin')->id());

        abort_if($path === null, 404);

        $disk = Storage::disk('private');

        return $disk->download(
            $path,
            'masterdata-model-'.Date::createFromTimestamp($disk->lastModified($path), config('app.timezone'))->format('YmdHis').'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /**
     * Store the uploaded model bundle and queue its validation and import; the uploader is notified when it is done.
     */
    public function import(ModelImportRequest $request): JsonResponse
    {
        $admin = auth()->guard('admin')->user();

        ImportModelBundle::dispatch(
            $this->store->store($request->file('file'), (int) $admin?->id),
            $request->boolean('publish'),
            (int) $admin?->id,
            $this->tracker->open((int) $admin?->id)->id,
        );

        return new JsonResponse(['message' => trans('masterdata::app.model-transfer.import.queued')]);
    }

    /**
     * Download the error report of a refused import to the admin who uploaded it.
     */
    public function report(ModelImportReportRequest $request, string $report): Response
    {
        $path = $this->store->reportPath($report, (int) auth()->guard('admin')->id());

        abort_if($path === null, 404);

        return Storage::disk('private')->download($path, 'model-import-errors.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
