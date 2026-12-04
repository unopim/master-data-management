<?php

namespace Webkul\MasterDataManagement\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\MasterDataManagement\Http\Requests\AttributeReferenceOptionsRequest;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
use Webkul\MasterDataManagement\Services\MasterDataLabelResolver;

class AttributeReferenceController extends Controller
{
    protected const int OPTIONS_LIMIT = 20;

    public function __construct(protected MasterDataLabelResolver $labelResolver) {}

    /**
     * The records a master data reference attribute can point at, or the labels of the codes already stored.
     */
    public function options(AttributeReferenceOptionsRequest $request, int $attributeId): JsonResponse
    {
        $reference = AttributeMasterDataReference::query()->with('entityType')->where('attribute_id', $attributeId)->first() ?? abort(404);

        Gate::authorize('masterdata.records.viewAny', $reference->entityType);

        $entityTypeId = (int) $reference->entity_type_id;

        $codes = $request->validated('identifiers.values', []);

        $options = $codes !== []
            ? $this->labelResolver->options($entityTypeId, $codes)
            : $this->labelResolver->search($entityTypeId, (string) $request->validated('query', ''), self::OPTIONS_LIMIT);

        return new JsonResponse(['options' => $options, 'page' => 1, 'lastPage' => 1]);
    }
}
