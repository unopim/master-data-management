<?php

namespace Webkul\MasterDataManagement\Matching;

/**
 * Works out which required fields an incoming row leaves empty, so the create dialog can ask a steward for them.
 *
 * A required field the row does not supply is editable when the record form has a plain control for it; a required
 * reference field or a field with no control is only reported, as a row cannot fill it here.
 */
class MissingRequiredFields
{
    /**
     * Split the required controls the row leaves empty into those the dialog can collect and those it cannot.
     *
     * @param  list<array{group: ?string, fields: list<array<string, mixed>>}>  $groups
     * @param  array<string, mixed>  $payloadValues
     * @return array{editable: list<array<string, mixed>>, blocked: list<string>}
     */
    public function partition(array $groups, array $payloadValues): array
    {
        $editable = [];
        $blocked = [];

        foreach ($groups as $group) {
            foreach ($group['fields'] as $control) {
                if (! $control['required'] || ! $this->isMissing($control, $payloadValues)) {
                    continue;
                }

                if ($control['control'] === null || $control['control'] === 'reference') {
                    $blocked[] = (string) $control['label'];

                    continue;
                }

                $editable[] = $control;
            }
        }

        return ['editable' => $editable, 'blocked' => $blocked];
    }

    /**
     * Combine the values the steward typed with the row's own values; the row wins and blank entries are dropped.
     *
     * @param  array<string, mixed>  $payloadValues
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed>
     */
    public function merge(array $payloadValues, array $submitted): array
    {
        return array_replace_recursive($this->prune($submitted), $this->prune($payloadValues));
    }

    /**
     * Whether the row leaves the control's value empty.
     *
     * @param  array<string, mixed>  $control
     * @param  array<string, mixed>  $payloadValues
     */
    protected function isMissing(array $control, array $payloadValues): bool
    {
        $value = $control['locale'] === null
            ? ($payloadValues['common'][$control['code']] ?? null)
            : ($payloadValues['locale_specific'][$control['locale']][$control['code']] ?? null);

        if (is_array($value)) {
            $value = $this->prune($value);
        }

        return $this->isBlank($value);
    }

    /**
     * Remove blank entries from the values, at every depth.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    protected function prune(array $values): array
    {
        $kept = [];

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $value = $this->prune($value);
            }

            if (! $this->isBlank($value)) {
                $kept[$key] = $value;
            }
        }

        return $kept;
    }

    protected function isBlank(mixed $value): bool
    {
        return in_array($value, [null, '', []], true);
    }
}
