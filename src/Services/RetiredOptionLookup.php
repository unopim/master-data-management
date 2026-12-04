<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Facades\DB;

class RetiredOptionLookup
{
    /**
     * The option codes held by a product field value, whatever shape the product form hands over: a code, a list or
     * comma separated string of codes, or the JSON of the selected option objects the form builds for the picker.
     *
     * @return list<string>
     */
    public function selectedCodes(mixed $value): array
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['{', '['], true)) {
            $value = json_decode($value, true) ?? $value;
        }

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        $items = is_array($value) && isset($value['code']) ? [$value] : (array) $value;

        return array_values(array_unique(array_filter(array_map(
            fn ($item): string => trim((string) (is_array($item) ? ($item['code'] ?? '') : $item)),
            $items,
        ), fn (string $code): bool => $code !== '')));
    }

    /**
     * Which of the given option codes of the attribute are retired in its linked code list, with their label in the
     * current locale or the code when it has none. Empty without a query when no code is given.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public function retired(int $attributeId, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $rows = DB::table('mdm_code_list_option_states as state')
            ->join('attribute_options as option', fn ($join) => $join->on('option.attribute_id', '=', 'state.attribute_id')->on('option.code', '=', 'state.code'))
            ->leftJoin('attribute_option_translations as label', fn ($join) => $join->on('label.attribute_option_id', '=', 'option.id')->where('label.locale', core()->getRequestedLocaleCode()))
            ->where('state.attribute_id', $attributeId)
            ->whereIn('state.code', $codes)
            ->whereNotNull('state.retired_at')
            ->orderBy('state.code')
            ->get(['state.code', 'label.label']);

        return $rows->mapWithKeys(fn ($row): array => [$row->code => filled($row->label) ? $row->label : $row->code])->all();
    }
}
