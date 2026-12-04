<?php

namespace Webkul\MasterDataManagement\Services\ModelTransfer;

/**
 * How a queued model import is cut into batches: one to validate the whole bundle, then one per chunk of code lists,
 * entity types and relation types, and, when publishing, one per chunk of entity types. Each batch after the first
 * commits on its own, so the tracker shows real progress.
 */
final class ModelImportPlan
{
    public const string VALIDATE = 'validate';

    public const string CODE_LISTS = 'code_lists';

    public const string ENTITY_TYPES = 'entity_types';

    public const string RELATION_TYPES = 'relation_types';

    public const string PUBLISH = 'publish';

    public const int LISTS_PER_BATCH = 5;

    public const int DEFAULT_CHUNK_SIZE = 100;

    /**
     * Entity types and relation types per batch.
     */
    public static function chunkSize(): int
    {
        return max(1, (int) (config('masterdata.model_transfer.chunk_size') ?? self::DEFAULT_CHUNK_SIZE));
    }

    /**
     * The number of batches of each phase for a bundle.
     *
     * @param  array<mixed>  $bundle
     * @return array<string, int>
     */
    public static function of(array $bundle, bool $publish): array
    {
        $lists = count((array) ($bundle['code_lists'] ?? []));
        $types = count((array) ($bundle['entity_types'] ?? []));
        $relations = count((array) ($bundle['relation_types'] ?? []));

        $plan = [
            self::VALIDATE       => 1,
            self::CODE_LISTS     => (int) ceil($lists / self::LISTS_PER_BATCH),
            self::ENTITY_TYPES   => (int) ceil($types / self::chunkSize()),
            self::RELATION_TYPES => (int) ceil($relations / self::chunkSize()),
        ];

        if ($publish) {
            $plan[self::PUBLISH] = max((int) ceil($types / self::chunkSize()), $lists > 0 ? 1 : 0);
        }

        return array_filter($plan);
    }
}
