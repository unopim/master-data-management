<?php

namespace Webkul\MasterDataManagement\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\MasterDataManagement\Http\Controllers\Concerns\RespondsWithRedirect;
use Webkul\MasterDataManagement\Http\Requests\ModelExportRequest;
use Webkul\MasterDataManagement\Http\Requests\ModelImportReportRequest;
use Webkul\MasterDataManagement\Http\Requests\ModelImportRequest;
use Webkul\MasterDataManagement\Jobs\ImportModelBundle;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleExporter;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelImportStore;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelImportTracker;

class ModelTransferController extends Controller
{
    use RespondsWithRedirect;

    public function __construct(
        protected ModelBundleExporter $exporter,
        protected ModelImportStore $store,
        protected ModelImportTracker $tracker,
    ) {}

    /**
     * Download the model bundle of the chosen entity types, or of the whole model.
     */
    public function export(ModelExportRequest $request): StreamedResponse
    {
        $bundle = $this->exporter->export($request->typeCodes());

        return response()->streamDownload(
            function () use ($bundle): void {
                echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            },
            'masterdata-model-'.Date::now()->format('YmdHis').'.json',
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

        return $this->redirectResponse(
            route('admin.masterdata.entity_types.index'),
            trans('masterdata::app.model-transfer.import.queued'),
        );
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
