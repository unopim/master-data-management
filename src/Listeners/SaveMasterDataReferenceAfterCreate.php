<?php

namespace Webkul\MasterDataManagement\Listeners;

use Webkul\Attribute\Models\Attribute;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;

class SaveMasterDataReferenceAfterCreate
{
    /**
     * Save the entity type and selection mode the create form collected. They are validated by the before listener
     * and stay fixed afterwards: stored uuids would point at the wrong entity type if either changed.
     */
    public function handle(?Attribute $attribute): void
    {
        if (! $attribute instanceof Attribute || $attribute->type !== AttributeMasterDataReference::ATTRIBUTE_TYPE) {
            return;
        }

        AttributeMasterDataReference::query()->create([
            'attribute_id'   => $attribute->id,
            'entity_type_id' => (int) request('master_data_entity_type_id'),
            'multiple'       => request('master_data_selection') === ValidateMasterDataReferenceBeforeCreate::MULTIPLE,
        ]);
    }
}
