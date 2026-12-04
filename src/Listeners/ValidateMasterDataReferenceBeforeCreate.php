<?php

namespace Webkul\MasterDataManagement\Listeners;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Webkul\MasterDataManagement\Enums\EntityTypeStatus;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
use Webkul\MasterDataManagement\Models\EntityTypeProxy;
use Webkul\MasterDataManagement\Security\EntityTypePermissions;

class ValidateMasterDataReferenceBeforeCreate
{
    public const string SINGLE = 'single';

    public const string MULTIPLE = 'multiple';

    public function __construct(protected EntityTypePermissions $entityTypePermissions) {}

    /**
     * Validate the entity type and selection mode before the attribute is created, so a bad choice never leaves an
     * attribute behind that blocks the resubmit on its unique code.
     */
    public function handle(): void
    {
        if (request('type') !== AttributeMasterDataReference::ATTRIBUTE_TYPE) {
            return;
        }

        Validator::make(request()->all(), [
            'master_data_entity_type_id' => [
                'required',
                'integer',
                Rule::exists(EntityTypeProxy::modelClass(), 'id')->where(fn ($query) => $query->where('status', '!=', EntityTypeStatus::Archived->value)),
                $this->mustBeVisible(),
            ],
            'master_data_selection' => ['required', Rule::in([self::SINGLE, self::MULTIPLE])],
        ])->validate();
    }

    /**
     * Only entity types the admin may view can be chosen.
     */
    protected function mustBeVisible(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $visible = $this->entityTypePermissions->visibleEntityTypeIds(auth()->guard('admin')->user());

            if ($visible !== null && ! in_array((int) $value, $visible, true)) {
                $fail('masterdata::app.attribute-type.entity-type-not-visible')->translate();
            }
        };
    }
}
