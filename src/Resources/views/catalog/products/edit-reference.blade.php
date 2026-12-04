@php
    use Webkul\MasterDataManagement\Models\AttributeMasterDataReference;
    use Webkul\MasterDataManagement\Services\MasterDataLabelResolver;

    $reference = AttributeMasterDataReference::query()->where('attribute_id', $field->id)->first();

    $codes = array_values(array_filter(
        is_array($value) ? $value : explode(',', (string) $value),
        static fn ($code): bool => $code !== '' && $code !== null,
    ));

    $selected = $reference && $codes !== []
        ? resolve(MasterDataLabelResolver::class)->options((int) $reference->entity_type_id, $codes)
        : [];

    $multiple = (bool) $reference?->multiple;

    $selectedJson = $selected === [] ? '' : json_encode($multiple ? $selected : $selected[0]);
@endphp

<x-admin::form.control-group.control
    :type="$multiple ? 'multiselect' : 'select'"
    :id="$field->code"
    :name="$fieldName"
    ::rules="{{ $field->getValidationsField() }}"
    :label="$fieldLabel ?? ($field->name ?: $field->code)"
    :value="$selectedJson"
    :options="json_encode([])"
    track-by="code"
    label-by="label"
    async="true"
    :list-route="route('admin.masterdata.attribute_references.options', $field->id)"
/>
