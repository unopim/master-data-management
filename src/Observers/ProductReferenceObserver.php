<?php

namespace Webkul\MasterDataManagement\Observers;

use Illuminate\Validation\ValidationException;
use Webkul\MasterDataManagement\Services\MasterDataLabelResolver;
use Webkul\MasterDataManagement\Services\MasterDataReferenceConfig;
use Webkul\Product\Models\Product;

/**
 * Checks the record codes saved in master data reference attributes, whichever way the product is saved.
 */
class ProductReferenceObserver
{
    public const int MAX_MULTIPLE = 50;

    public function __construct(
        protected MasterDataLabelResolver $labelResolver,
        protected MasterDataReferenceConfig $config,
    ) {}

    /**
     * Reject codes that are newly chosen but cannot be picked; codes the product already held are left alone.
     *
     * @throws ValidationException
     */
    public function saving(Product $product): void
    {
        $submitted = $this->referenceValues($this->decode($product->values));

        if ($submitted === []) {
            return;
        }

        $config = $this->configFor(array_keys($submitted));

        if ($config === []) {
            return;
        }

        $held = $this->referenceValues($this->decode($product->getOriginal('values')));

        $errors = [];

        foreach ($submitted as $code => $values) {
            if (! isset($config[$code])) {
                continue;
            }

            $codes = array_values(array_unique($values));

            $keep = $held[$code] ?? [];

            foreach ($this->violations($config[$code], $codes, $keep, ! $product->exists) as $message) {
                $errors["values.$code"][] = $message;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array{entity_type_id: int, multiple: bool}  $config
     * @param  list<string>  $codes
     * @param  list<string>  $held
     * @param  bool  $creating  A product being created can be a copy of one that holds retired records, so only unknown codes fail.
     * @return list<string>
     */
    protected function violations(array $config, array $codes, array $held, bool $creating = false): array
    {
        if (! $config['multiple'] && count($codes) > 1) {
            return [trans('masterdata::app.attribute-type.single-only')];
        }

        if (count($codes) > self::MAX_MULTIPLE) {
            return [trans('masterdata::app.attribute-type.too-many', ['max' => self::MAX_MULTIPLE])];
        }

        $messages = [];

        $resolved = $this->labelResolver->resolve($config['entity_type_id'], array_values(array_diff($codes, $held)));

        foreach ($resolved as $code => $entry) {
            $rejected = $creating
                ? $entry['state'] === MasterDataLabelResolver::STATE_UNAVAILABLE
                : $entry['state'] !== MasterDataLabelResolver::STATE_LIVE;

            if ($rejected) {
                $messages[] = trans('masterdata::app.attribute-type.not-selectable', ['code' => $code]);
            }
        }

        return $messages;
    }

    /**
     * The reference attribute values of every scope, as the codes held per attribute code.
     *
     * Only attributes of the reference type are looked at, so the scan stays one pass over the values.
     *
     * @return array<string, list<string>>
     */
    protected function referenceValues(array $values): array
    {
        $found = [];

        foreach ($this->scopes($values) as $scope) {
            foreach ($scope as $attributeCode => $value) {
                // Core stores a multiple selection as one comma separated string, so a string is split.
                $codes = array_values(array_filter(
                    is_array($value) ? $value : explode(',', is_string($value) ? $value : ''),
                    static fn ($item): bool => is_string($item) && $item !== '',
                ));

                if ($codes !== []) {
                    $found[$attributeCode] = array_merge($found[$attributeCode] ?? [], $codes);
                }
            }
        }

        return $found;
    }

    /**
     * Narrow the attribute codes down to the reference ones, with their entity type and selection.
     *
     * @param  list<string>  $attributeCodes
     * @return array<string, array{entity_type_id: int, multiple: bool}>
     */
    protected function configFor(array $attributeCodes): array
    {
        return $this->config->forCodes($attributeCodes);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function scopes(array $values): array
    {
        $scopes = [];

        foreach ($values as $scope => $scoped) {
            if (! is_array($scoped)) {
                continue;
            }

            if ($scope === 'common') {
                $scopes[] = $scoped;

                continue;
            }

            // Keyed by channel and/or locale code, so walk the levels instead of spreading string keys.
            $depth = match ($scope) {
                'channel_specific', 'locale_specific' => 1,
                'channel_locale_specific'             => 2,
                default                               => 0,
            };

            foreach ($this->collectScopes($scoped, $depth) as $found) {
                $scopes[] = $found;
            }
        }

        return $scopes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function collectScopes(array $level, int $depth): array
    {
        if ($depth === 0) {
            return [];
        }

        $found = [];

        foreach ($level as $inner) {
            if (! is_array($inner)) {
                continue;
            }

            if ($depth === 1) {
                $found[] = $inner;

                continue;
            }

            foreach ($this->collectScopes($inner, $depth - 1) as $deeper) {
                $found[] = $deeper;
            }
        }

        return $found;
    }

    protected function decode(mixed $values): array
    {
        if (is_string($values)) {
            $values = json_decode($values, true);
        }

        return is_array($values) ? $values : [];
    }
}
