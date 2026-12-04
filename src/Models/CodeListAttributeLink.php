<?php

namespace Webkul\MasterDataManagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\MasterDataManagement\Contracts\CodeListAttributeLink as CodeListAttributeLinkContract;

#[Fillable([
    'code_list_id',
    'attribute_id',
    'sync_enabled',
    'status',
    'last_synced_at',
    'last_error',
    'option_count',
    'retired_count',
])]
#[Table(name: 'mdm_code_list_attribute_links')]
class CodeListAttributeLink extends Model implements CodeListAttributeLinkContract
{
    public const string STATUS_QUEUED = 'queued';

    public const string STATUS_SYNCED = 'synced';

    public const string STATUS_FAILED = 'failed';

    /**
     * Get the code list whose codes become options.
     */
    public function codeList(): BelongsTo
    {
        return $this->belongsTo(CodeListProxy::modelClass());
    }

    /**
     * Get the attribute that receives the options.
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(AttributeProxy::modelClass());
    }

    /**
     * Typecasts the defined columns into given types.
     */
    protected function casts(): array
    {
        return [
            'code_list_id'   => 'integer',
            'attribute_id'   => 'integer',
            'sync_enabled'   => 'boolean',
            'last_synced_at' => 'datetime',
            'option_count'   => 'integer',
            'retired_count'  => 'integer',
        ];
    }
}
