<?php

namespace Webkul\MasterDataManagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\MasterDataManagement\Contracts\AttributeMasterDataReference as AttributeMasterDataReferenceContract;

#[Fillable([
    'attribute_id',
    'entity_type_id',
    'multiple',
])]
#[Table(name: 'mdm_attribute_master_data_references')]
class AttributeMasterDataReference extends Model implements AttributeMasterDataReferenceContract
{
    /**
     * The attribute type key the reference configuration belongs to.
     */
    public const string ATTRIBUTE_TYPE = 'master_data_reference';

    /**
     * Get the attribute that holds the reference.
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(AttributeProxy::modelClass());
    }

    /**
     * Get the entity type whose records can be chosen.
     */
    public function entityType(): BelongsTo
    {
        return $this->belongsTo(EntityTypeProxy::modelClass());
    }

    /**
     * Typecasts the defined columns into given types.
     */
    protected function casts(): array
    {
        return [
            'attribute_id'   => 'integer',
            'entity_type_id' => 'integer',
            'multiple'       => 'boolean',
        ];
    }
}
