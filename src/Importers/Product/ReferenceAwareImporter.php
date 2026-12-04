<?php

namespace Webkul\MasterDataManagement\Importers\Product;

use Webkul\MasterDataManagement\Rules\MasterDataReferenceCodes;
use Webkul\MasterDataManagement\Services\MasterDataReferenceConfig;

/**
 * The product importer bound by the installation (core, or the DAM / measurement subclass), with master data reference columns validated against the records of their entity type.
 *
 * The import writes products in bulk without Eloquent events, so the save-time check never runs here.
 */
class ReferenceAwareImporter extends ReferenceImporterBase
{
    /**
     * @var array<string, array{entity_type_id: int, multiple: bool}>
     */
    protected array $referenceConfig = [];

    public function getValidationRules(array $rowData): array
    {
        $rules = parent::getValidationRules($rowData);

        $unknown = array_values(array_diff(array_keys($rules), array_keys($this->referenceConfig)));

        if ($unknown !== []) {
            // Codes with no reference config are stored as empty so each attribute is looked up once per import.
            $found = resolve(MasterDataReferenceConfig::class)->forCodes($unknown);

            foreach ($unknown as $code) {
                $this->referenceConfig[$code] = $found[$code] ?? [];
            }
        }

        foreach ($rules as $code => $attributeRules) {
            $config = $this->referenceConfig[$code] ?? [];

            if ($config !== []) {
                $rules[$code] = [...(array) $attributeRules, new MasterDataReferenceCodes($config['entity_type_id'], $config['multiple'])];
            }
        }

        return $rules;
    }
}
