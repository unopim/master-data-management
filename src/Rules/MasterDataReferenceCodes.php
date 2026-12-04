<?php

namespace Webkul\MasterDataManagement\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webkul\MasterDataManagement\Observers\ProductReferenceObserver;
use Webkul\MasterDataManagement\Services\MasterDataLabelResolver;

/**
 * Checks the codes of an imported master data reference value: they must name records of the attribute's entity type.
 *
 * Retired and merged records are accepted so a file exported earlier can be imported again; only codes that match
 * no record the admin can see are rejected.
 */
class MasterDataReferenceCodes implements ValidationRule
{
    public function __construct(
        protected int $entityTypeId,
        protected bool $multiple,
    ) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $codes = array_values(array_unique(array_filter(
            array_map(trim(...), explode(',', is_scalar($value) ? (string) $value : '')),
            static fn (string $code): bool => $code !== '',
        )));

        if (! $this->multiple && count($codes) > 1) {
            $fail('masterdata::app.attribute-type.single-only')->translate();

            return;
        }

        if (count($codes) > ProductReferenceObserver::MAX_MULTIPLE) {
            $fail('masterdata::app.attribute-type.too-many')->translate(['max' => ProductReferenceObserver::MAX_MULTIPLE]);

            return;
        }

        $resolved = resolve(MasterDataLabelResolver::class)->resolve($this->entityTypeId, $codes);

        foreach ($resolved as $code => $entry) {
            if ($entry['state'] === MasterDataLabelResolver::STATE_UNAVAILABLE) {
                $fail('masterdata::app.attribute-type.unknown-code')->translate(['code' => $code]);

                return;
            }
        }
    }
}
