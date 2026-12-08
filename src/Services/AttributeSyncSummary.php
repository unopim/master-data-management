<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Facades\DB;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;

class AttributeSyncSummary
{
    public const int LIST_LIMIT = 20;

    /**
     * What the attribute edit page shows about the code list behind an attribute: its link, the options retired from
     * it, the first few of them with their label in the current locale. Null when there is nothing to show.
     *
     * @return array{link: CodeListAttributeLink|null, total: int, retired: array<string, string>}|null
     */
    public function for(int $attributeId): ?array
    {
        $link = CodeListAttributeLink::query()->with('codeList:id,code')->where('attribute_id', $attributeId)->first();

        $states = DB::table('mdm_code_list_option_states as state')->where('state.attribute_id', $attributeId)->whereNotNull('state.retired_at');

        $total = (clone $states)->count();

        if ($link === null && $total === 0) {
            return null;
        }

        $retired = $total === 0 ? [] : (clone $states)
            ->leftJoin('attribute_options as option', fn ($join) => $join->on('option.attribute_id', '=', 'state.attribute_id')->on('option.code', '=', 'state.code'))
            ->leftJoin('attribute_option_translations as label', fn ($join) => $join->on('label.attribute_option_id', '=', 'option.id')->where('label.locale', core()->getRequestedLocaleCode()))
            ->orderBy('state.code')
            ->limit(self::LIST_LIMIT)
            ->get(['state.code', 'label.label'])
            ->mapWithKeys(fn ($row): array => [$row->code => filled($row->label) ? $row->label : $row->code])
            ->all();

        return ['link' => $link, 'total' => $total, 'retired' => $retired];
    }
}
