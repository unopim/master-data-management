<?php

namespace Webkul\MasterDataManagement\Http\Requests\Concerns;

use Illuminate\Support\Arr;

/**
 * The admin switch control posts a hidden 0 and the switch under one field name, so a switch arrives as a list (the
 * last value is its state), as the text "true" / "false", or as 0 / 1. Reading it as a boolean before validation keeps
 * the `boolean` rule working for every form; a value that is not a boolean is left as sent and still fails the rule.
 */
trait ReadsSwitches
{
    /**
     * Cast each submitted switch to a boolean. Names may use dot notation, such as `settings.match_on_write`.
     *
     * @param  array<int, string>  $switches
     */
    protected function readSwitches(array $switches): void
    {
        $input = $this->all();
        $changed = [];

        foreach ($switches as $switch) {
            if (! Arr::has($input, $switch)) {
                continue;
            }

            $value = Arr::get($input, $switch);

            $state = filter_var(is_array($value) ? Arr::last($value) : $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($state === null) {
                continue;
            }

            Arr::set($input, $switch, $state);
            $changed[] = Arr::first(explode('.', $switch));
        }

        $this->merge(Arr::only($input, array_unique($changed)));
    }
}
