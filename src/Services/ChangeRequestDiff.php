<?php

namespace Webkul\MasterDataManagement\Services;

use Webkul\MasterDataManagement\Enums\ChangeOperation;
use Webkul\MasterDataManagement\Models\ChangeRequest;
use Webkul\MasterDataManagement\Models\Field;
use Webkul\MasterDataManagement\Models\Record;
use Webkul\MasterDataManagement\Repositories\FieldRepository;
use Webkul\MasterDataManagement\Repositories\RecordRepository;
use Webkul\User\Models\Admin;

/**
 * Lists what a held change alters: label, status, parent, each field value and each reference, before and after.
 *
 * A changed file or image row names each side by its file name, with a link while the file is stored.
 *
 * @phpstan-type DiffRow array{label: string, before: string, after: string, before_url?: ?string, after_url?: ?string}
 */
class ChangeRequestDiff
{
    public function __construct(
        protected FieldRuleBuilder $fieldRuleBuilder,
        protected RecordFormBuilder $recordFormBuilder,
        protected RecordRepository $recordRepository,
        protected FieldRepository $fieldRepository,
        protected RecordFiles $recordFiles,
    ) {}

    /**
     * The changed attributes of the request, in form order; a create lists every value it sets.
     *
     * @return list<DiffRow>
     */
    public function rows(ChangeRequest $changeRequest, ?Admin $admin = null): array
    {
        $before = (array) ($changeRequest->before ?? []);
        $after = (array) ($changeRequest->after ?? []);

        if ($changeRequest->operation->touchesXrefs()) {
            return [$this->xrefRow((array) ($before['xref'] ?? []), (array) ($after['xref'] ?? []))];
        }

        $rows = [];

        if ($changeRequest->operation === ChangeOperation::Create) {
            $rows[] = $this->row(
                trans('masterdata::app.records.fields.code'),
                null,
                $after['code'] ?? trans('masterdata::app.approvals.diff.generated-code'),
            );
        }

        $rows[] = $this->row(trans('masterdata::app.records.fields.label'), $before['label'] ?? null, $after['label'] ?? null);

        $rows[] = $this->row(
            trans('masterdata::app.records.fields.status'),
            $this->status($before['status'] ?? null),
            $this->status($after['status'] ?? null),
        );

        $rows[] = $this->parentRow($before['parent_id'] ?? null, $after['parent_id'] ?? null, $admin);

        $labels = $this->fieldRuleBuilder->fieldLabels($changeRequest->entityType);

        $fields = $this->fieldRepository->activeFor($changeRequest->entity_type_id)->keyBy('code')->all();

        $old = $this->flatten((array) ($before['values'] ?? []), $labels, $fields);
        $new = $this->flatten((array) ($after['values'] ?? []), $labels, $fields);

        foreach (array_keys($old + $new) as $key) {
            $side = $new[$key] ?? $old[$key];

            $row = $this->row($side['label'], $old[$key]['value'] ?? null, $new[$key]['value'] ?? null);

            $rows[] = in_array(($fields[$side['code']] ?? null)?->type, RecordFiles::TYPES, true) ? $row + ['file' => [$side['code'], $side['locale']]] : $row;
        }

        array_push($rows, ...$this->referenceRows((array) ($before['references'] ?? []), (array) ($after['references'] ?? []), $labels, $admin));

        $rows = array_values(array_filter($rows, fn (array $row): bool => $row['before'] !== $row['after']));

        $record = $changeRequest->record_id === null ? null : $this->recordRepository->find($changeRequest->record_id);

        return array_map(fn (array $row): array => isset($row['file']) ? $this->fileRow($changeRequest, $record, $row) : $row, $rows);
    }

    /**
     * Name the stored files of a changed file row and link those still on disk. Done after the unchanged rows are
     * dropped, since a replacement may keep the file name.
     *
     * @param  array{label: string, before: string, after: string, file: array{0: string, 1: ?string}}  $row
     * @return DiffRow
     */
    protected function fileRow(ChangeRequest $changeRequest, ?Record $record, array $row): array
    {
        [$code, $locale] = $row['file'];

        unset($row['file']);

        foreach (['before', 'after'] as $side) {
            if (! $this->recordFiles->owns($row[$side])) {
                continue;
            }

            $row[$side] = basename($row[$side]);

            $row[$side.'_url'] = $this->recordFiles->requestPath($changeRequest, $record, $side, $code, $locale) === null
                ? null
                : route('admin.masterdata.approvals.file', array_filter(['id' => $changeRequest->id, 'side' => $side, 'fieldCode' => $code, 'locale' => $locale]));
        }

        return $row;
    }

    /**
     * Build the row of a held link or unlink: the source system's external id before and after.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return DiffRow
     */
    protected function xrefRow(array $before, array $after): array
    {
        return $this->row(
            trans('masterdata::app.approvals.diff.xref', ['system' => $after['source_system'] ?? $before['source_system'] ?? '']),
            $before['external_id'] ?? null,
            $after['external_id'] ?? null,
        );
    }

    /**
     * Build the parent row, naming each parent by its code.
     *
     * @return DiffRow
     */
    protected function parentRow(mixed $before, mixed $after, ?Admin $admin): array
    {
        $ids = array_values(array_filter([$before, $after], is_numeric(...)));

        $codes = $this->recordRepository->codesByIds(array_map(intval(...), $ids), $admin);

        $name = fn (mixed $id): string => $id === null
            ? trans('masterdata::app.hierarchy.no-parent')
            : ($codes[(int) $id] ?? trans('masterdata::app.hierarchy.hidden-parent'));

        return $this->row(trans('masterdata::app.approvals.diff.parent'), $name($before), $name($after));
    }

    /**
     * Build one row per reference field, naming each referenced record by its code.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, string>  $labels
     * @return list<DiffRow>
     */
    protected function referenceRows(array $before, array $after, array $labels, ?Admin $admin): array
    {
        $uuids = array_values(array_unique(array_map(strval(...), array_merge(...array_values(array_map(
            fn (mixed $list): array => (array) $list,
            $before + $after,
        ))))));

        $ids = $this->recordRepository->idsByUuids($uuids);

        $codes = $this->recordRepository->codesByIds(array_values(array_unique($ids)), $admin);

        $name = fn (mixed $list): ?string => implode(', ', array_map(
            fn (mixed $uuid): string => $codes[$ids[(string) $uuid] ?? 0] ?? trans('masterdata::app.approvals.diff.hidden-record'),
            (array) $list,
        )) ?: null;

        $rows = [];

        foreach (array_keys($before + $after) as $code) {
            $rows[] = $this->row($labels['values.common.'.$code] ?? (string) $code, $name($before[$code] ?? []), $name($after[$code] ?? []));
        }

        return $rows;
    }

    /**
     * Flatten a values document into display rows keyed by section, locale and field code.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $labels
     * @param  array<string, Field>  $fields  Active fields keyed by code.
     * @return array<string, array{label: string, value: string, code: string, locale: ?string}>
     */
    protected function flatten(array $values, array $labels, array $fields): array
    {
        $rows = [];

        foreach ((array) ($values['common'] ?? []) as $code => $value) {
            $rows['common.'.$code] = [
                'label'  => $labels['values.common.'.$code] ?? (string) $code,
                'value'  => $this->recordFormBuilder->display($value, $fields[$code] ?? null),
                'code'   => (string) $code,
                'locale' => null,
            ];
        }

        foreach ((array) ($values['locale_specific'] ?? []) as $locale => $localeValues) {
            foreach ((array) $localeValues as $code => $value) {
                $rows['locale.'.$locale.'.'.$code] = [
                    'label'  => ($labels['values.locale_specific.*.'.$code] ?? (string) $code).' ('.$locale.')',
                    'value'  => $this->recordFormBuilder->display($value, $fields[$code] ?? null),
                    'code'   => (string) $code,
                    'locale' => (string) $locale,
                ];
            }
        }

        return $rows;
    }

    /**
     * Translate a stored record status.
     */
    protected function status(mixed $status): ?string
    {
        return is_string($status) && $status !== '' ? trans('masterdata::app.records.statuses.'.$status) : null;
    }

    /**
     * Build one diff row with display strings.
     *
     * @return DiffRow
     */
    protected function row(string $label, mixed $before, mixed $after): array
    {
        return [
            'label'  => $label,
            'before' => $this->recordFormBuilder->display($before),
            'after'  => $this->recordFormBuilder->display($after),
        ];
    }
}
