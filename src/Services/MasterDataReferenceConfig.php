<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Facades\DB;
use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;

/**
 * Looks up which attribute codes are master data references, with the entity type and selection each one is locked to.
 */
class MasterDataReferenceConfig
{
    /**
     * @param  list<string>  $attributeCodes
     * @return array<string, array{entity_type_id: int, multiple: bool}> Keyed by attribute code; other codes are left out.
     */
    public function forCodes(array $attributeCodes): array
    {
        if ($attributeCodes === []) {
            return [];
        }

        $table = (new AttributeMasterDataReference)->getTable();

        return DB::table($table)
            ->join('attributes', 'attributes.id', '=', $table.'.attribute_id')
            ->whereIn('attributes.code', $attributeCodes)
            ->get(['attributes.code', $table.'.entity_type_id', $table.'.multiple'])
            ->mapWithKeys(fn ($row): array => [$row->code => ['entity_type_id' => (int) $row->entity_type_id, 'multiple' => (bool) $row->multiple]])
            ->all();
    }

    /**
     * The given entity type ids that at least one reference attribute points at.
     *
     * @param  list<int>  $entityTypeIds
     * @return list<int>
     */
    public function entityTypeIdsInUse(array $entityTypeIds): array
    {
        if ($entityTypeIds === []) {
            return [];
        }

        return DB::table((new AttributeMasterDataReference)->getTable())
            ->whereIn('entity_type_id', $entityTypeIds)
            ->distinct()
            ->pluck('entity_type_id')
            ->map(intval(...))
            ->all();
    }
}
