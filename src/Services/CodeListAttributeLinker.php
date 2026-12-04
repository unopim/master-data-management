<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Facades\DB;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;

class CodeListAttributeLinker
{
    /**
     * Link the code list to the attribute, or remove its link when no attribute is given. Pointing the link at a
     * different attribute starts the status over, because the new attribute has not been synced yet. The old attribute is
     * released, so its options stay as ordinary options.
     */
    public function apply(int $codeListId, ?int $attributeId, bool $syncEnabled): ?CodeListAttributeLink
    {
        $link = CodeListAttributeLink::query()->where('code_list_id', $codeListId)->first();

        if ($attributeId === null) {
            $link?->delete();

            if ($link !== null) {
                $this->release((int) $link->attribute_id);
            }

            return null;
        }

        $link ??= new CodeListAttributeLink(['code_list_id' => $codeListId]);

        if ($link->exists && (int) $link->attribute_id !== $attributeId) {
            $this->release((int) $link->attribute_id);

            $link->fill(['status' => null, 'last_synced_at' => null, 'last_error' => null, 'option_count' => 0, 'retired_count' => 0]);
        }

        $link->fill(['attribute_id' => $attributeId, 'sync_enabled' => $syncEnabled])->save();

        return $link;
    }

    /**
     * Let go of an attribute: its options stay, all as ordinary options, because no code list manages the attribute
     * any more, so none of them is retired.
     */
    protected function release(int $attributeId): void
    {
        DB::table('mdm_code_list_option_states')->where('attribute_id', $attributeId)->delete();
    }
}
