<?php

namespace Webkul\MasterDataManagement\FieldTypes;

use Webkul\MasterDataManagement\Models\Field;

/**
 * A field type whose input has several parts, so an empty one is not null by itself.
 */
interface DetectsBlankInput
{
    /**
     * Whether the input holds no value at all and counts as empty.
     */
    public function isBlank(mixed $raw, Field $field): bool;
}
