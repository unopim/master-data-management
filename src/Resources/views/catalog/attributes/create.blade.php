@php
    $mdmVisible = resolve(\Webkul\MasterDataManagement\Security\EntityTypePermissions::class)
        ->visibleEntityTypeIds(auth()->guard('admin')->user());

    $mdmEntityTypes = resolve(\Webkul\MasterDataManagement\Repositories\EntityTypeRepository::class)->options($mdmVisible);
@endphp

<v-mdm-reference-fields
    :selected-type="selectedAttributeType"
    :entity-types='@json($mdmEntityTypes)'
    floating
></v-mdm-reference-fields>

@include('masterdata::catalog.attributes._reference-fields')
