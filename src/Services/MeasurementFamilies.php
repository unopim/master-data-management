<?php

namespace Webkul\MasterDataManagement\Services;

use Webkul\Measurement\Models\MeasurementFamily;

/**
 * Reads the families and units of the Measurement package that measurement fields draw from.
 */
class MeasurementFamilies
{
    /**
     * @var array<string, list<array{id: string, label: string, symbol: ?string}>>
     */
    protected array $units = [];

    /**
     * Every family with its units, as select options.
     *
     * @return list<array{id: string, label: string, units: list<array{id: string, label: string}>}>
     */
    public function options(): array
    {
        return MeasurementFamily::query()
            ->with(['translations', 'units.translations'])
            ->orderBy('code')
            ->get()
            ->map(fn (MeasurementFamily $family): array => [
                'id'    => $family->code,
                'label' => $this->label($family) ?: ($family->name ?: $family->code),
                'units' => $this->units[$family->code] = $this->toUnitOptions($family),
            ])
            ->all();
    }

    /**
     * The units of one family in their order; empty for an unknown family.
     *
     * @return list<array{id: string, label: string}>
     */
    public function unitOptions(string $familyCode): array
    {
        if (! array_key_exists($familyCode, $this->units)) {
            $family = MeasurementFamily::query()->with('units.translations')->where('code', $familyCode)->first();

            $this->units[$familyCode] = $family ? $this->toUnitOptions($family) : [];
        }

        return $this->units[$familyCode];
    }

    public function exists(string $familyCode): bool
    {
        return MeasurementFamily::query()->where('code', $familyCode)->exists();
    }

    public function hasUnit(string $familyCode, string $unitCode): bool
    {
        return in_array($unitCode, array_column($this->unitOptions($familyCode), 'id'), true);
    }

    public function unitCode(string $familyCode, string $unit): ?string
    {
        if ($this->hasUnit($familyCode, $unit)) {
            return $unit;
        }

        $matches = array_keys(array_column($this->unitOptions($familyCode), 'symbol', 'id'), $unit, true);

        return count($matches) === 1 ? (string) $matches[0] : null;
    }

    /**
     * @return list<array{id: string, label: string, symbol: ?string}>
     */
    protected function toUnitOptions(MeasurementFamily $family): array
    {
        return $family->getRelationValue('units')
            ->map(function ($unit): array {
                $label = $this->label($unit) ?: $unit->code;

                return ['id' => $unit->code, 'label' => $unit->symbol ? $label.' ('.$unit->symbol.')' : $label, 'symbol' => $unit->symbol];
            })
            ->values()
            ->all();
    }

    /**
     * The label of a family or unit in the current locale, if it has one.
     */
    protected function label(object $translatable): ?string
    {
        return $translatable->translations->firstWhere('locale', app()->getLocale())?->label;
    }
}
