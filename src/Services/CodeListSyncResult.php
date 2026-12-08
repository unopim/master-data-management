<?php

namespace Webkul\MasterDataManagement\Services;

final readonly class CodeListSyncResult
{
    public function __construct(
        public int $created,
        public int $total,
        public int $retired,
    ) {}
}
