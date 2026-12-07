<?php

namespace Webkul\MasterDataManagement\FieldTypes;

use Closure;
use Webkul\MasterDataManagement\Models\Field;
use Webkul\MasterDataManagement\Services\MeasurementFamilies;
use Webkul\MasterDataManagement\ValueObjects\IndexValue;

class MeasurementType extends AbstractFieldType implements DetectsBlankInput
{
    /**
     * {@inheritdoc}
     */
    public function code(): string
    {
        return 'measurement';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(Field $field): array
    {
        return [
            'bail',
            'array:value,unit',
            function (string $attribute, mixed $value, Closure $fail) use ($field): void {
                $measurement = $this->normalize($value);

                if ($measurement === null) {
                    $fail('masterdata::app.fields.validation.invalid-measurement')->translate();

                    return;
                }

                if ($field->measurement_family && resolve(MeasurementFamilies::class)->unitCode($field->measurement_family, $measurement['unit']) === null) {
                    $fail('masterdata::app.fields.validation.invalid-unit')->translate();
                }
            },
        ];
    }

    /**
     * Blank without a value and with no unit, or only the default one the admin form preselects.
     *
     * {@inheritdoc}
     */
    public function isBlank(mixed $raw, Field $field): bool
    {
        if (! is_array($raw) || filled($raw['value'] ?? null)) {
            return false;
        }

        return blank($raw['unit'] ?? null) || $raw['unit'] === $field->measurement_unit;
    }

    /**
     * Stored as `{value, unit}` with the value as a numeric string.
     *
     * {@inheritdoc}
     */
    public function cast(mixed $raw, Field $field): mixed
    {
        $measurement = $this->normalize($raw);

        if ($measurement !== null && $field->measurement_family) {
            $measurement['unit'] = resolve(MeasurementFamilies::class)->unitCode($field->measurement_family, $measurement['unit']) ?? $measurement['unit'];
        }

        return $measurement;
    }

    /**
     * {@inheritdoc}
     */
    public function indexValue(mixed $value, Field $field): IndexValue
    {
        return new IndexValue(numeric: $this->normalize($value)['value'] ?? null);
    }

    /**
     * The value as `{value, unit}`, or null when either part is missing or invalid.
     *
     * @return array{value: string, unit: string}|null
     */
    protected function normalize(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $value = is_bool($raw['value'] ?? null) ? null : $this->numericOrNull($raw['value'] ?? null);

        $unit = $raw['unit'] ?? null;

        if ($value === null || ! is_string($unit) || trim($unit) === '') {
            return null;
        }

        return ['value' => $value, 'unit' => trim($unit)];
    }
}
