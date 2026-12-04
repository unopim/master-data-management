<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\AttributeOptionProxy;
use Webkul\Attribute\Models\AttributeOptionTranslationProxy;
use Webkul\MasterDataManagement\Exceptions\CodeListSyncException;
use Webkul\MasterDataManagement\Models\CodeListAttributeLink;
use Webkul\MasterDataManagement\Repositories\CodeListVersionRepository;

/**
 * Copies the active codes of a code list's effective version into the options of the linked select or multiselect
 * attribute. Existing options with the same code are updated, and options of codes that left the list are kept and
 * only marked retired, because products may still hold them. A run first marks every live code retired, and the
 * codes it writes clear that mark again.
 */
class CodeListOptionSync
{
    public const int CHUNK = 500;

    public const array ATTRIBUTE_TYPES = ['select', 'multiselect'];

    public function __construct(protected CodeListVersionRepository $versions) {}

    /**
     * @throws CodeListSyncException
     */
    public function sync(CodeListAttributeLink $link): CodeListSyncResult
    {
        $attribute = $link->attribute;

        if ($attribute === null || ! in_array($attribute->type, self::ATTRIBUTE_TYPES, true)) {
            throw new CodeListSyncException(trans('masterdata::app.code-lists.attribute-sync.errors.attribute-type'));
        }

        $version = $this->versions->effectiveOn((int) $link->code_list_id, now());

        if ($version === null) {
            throw new CodeListSyncException(trans('masterdata::app.code-lists.attribute-sync.errors.no-version'));
        }

        $startedAt = now();

        DB::table('mdm_code_list_option_states')->where('attribute_id', $link->attribute_id)->whereNull('retired_at')->update(['retired_at' => $startedAt]);

        $today = $startedAt->toDateString();
        $created = 0;
        $total = 0;

        DB::table('mdm_codes')
            ->where('version_id', $version->id)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', $today))
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->chunkById(self::CHUNK, function ($codes) use ($link, $startedAt, &$created, &$total): void {
                DB::transaction(function () use ($codes, $link, $startedAt, &$created, &$total): void {
                    $created += $this->writeChunk($link, $codes->all(), $startedAt);
                    $total += $codes->count();
                });
            });

        $retired = DB::table('mdm_code_list_option_states')->where('attribute_id', $link->attribute_id)->whereNotNull('retired_at')->count();

        return new CodeListSyncResult($created, $total, $retired);
    }

    /**
     * @param  array<int, object>  $codes
     */
    protected function writeChunk(CodeListAttributeLink $link, array $codes, $startedAt): int
    {
        $option = AttributeOptionProxy::modelClass();

        $names = array_map(fn (object $code): string => $code->code, $codes);

        $existing = $option::query()->where('attribute_id', $link->attribute_id)->whereIn('code', $names)->pluck('id', 'code');

        $option::query()->upsert(
            array_map(fn (object $code): array => [
                'attribute_id' => $link->attribute_id,
                'code'         => $code->code,
                'sort_order'   => $code->sort,
            ], $codes),
            ['code', 'attribute_id'],
            ['sort_order'],
        );

        $ids = $option::query()->where('attribute_id', $link->attribute_id)->whereIn('code', $names)->pluck('id', 'code');

        $labels = DB::table('mdm_code_translations')
            ->whereIn('code_id', array_map(fn (object $code): int => (int) $code->id, $codes))
            ->whereNotNull('label')
            ->where('label', '!=', '')
            ->get(['code_id', 'locale', 'label'])
            ->groupBy('code_id');

        $rows = [];

        foreach ($codes as $code) {
            foreach ($labels->get($code->id, []) as $label) {
                $rows[] = ['attribute_option_id' => $ids[$code->code], 'locale' => $label->locale, 'label' => $label->label];
            }
        }

        if ($rows !== []) {
            AttributeOptionTranslationProxy::modelClass()::query()->upsert($rows, ['attribute_option_id', 'locale'], ['label']);
        }

        DB::table('mdm_code_list_option_states')->upsert(
            array_map(fn (object $code): array => [
                'attribute_id' => $link->attribute_id,
                'code_list_id' => $link->code_list_id,
                'code'         => $code->code,
                'synced_at'    => $startedAt,
                'retired_at'   => null,
            ], $codes),
            ['attribute_id', 'code'],
            ['code_list_id', 'synced_at', 'retired_at'],
        );

        return $ids->count() - $existing->count();
    }
}
