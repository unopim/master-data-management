<?php

namespace Webkul\MasterDataManagement\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Keeps the options of retired code list codes out of the admin option picker, so no new product takes one. It
 * applies only to the picker's search request: an option a product already holds is looked up by id, which it
 * still finds, and every other query on attribute options, such as the validation of that product, is untouched.
 */
class HideRetiredAttributeOptions implements Scope
{
    public const string PICKER_ROUTE = 'admin.catalog.options.fetch-all';

    public function apply(Builder $builder, Model $model): void
    {
        if (! request()->routeIs(self::PICKER_ROUTE) || filled(request()->input('identifiers.values'))) {
            return;
        }

        $builder->whereNotExists(fn ($query) => $query
            ->selectRaw('1')
            ->from('mdm_code_list_option_states')
            ->whereColumn('mdm_code_list_option_states.attribute_id', $model->qualifyColumn('attribute_id'))
            ->whereColumn('mdm_code_list_option_states.code', $model->qualifyColumn('code'))
            ->whereNotNull('mdm_code_list_option_states.retired_at'));
    }
}
