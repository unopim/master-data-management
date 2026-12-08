@php
    $mdmVisible = resolve(\Webkul\MasterDataManagement\Security\EntityTypePermissions::class)
        ->visibleEntityTypeIds(auth()->guard('admin')->user());

    $mdmEntityTypes = resolve(\Webkul\MasterDataManagement\Repositories\EntityTypeRepository::class)->options($mdmVisible);
@endphp

<v-mdm-reference-fields
    :selected-type="selectedType"
    :entity-types='@json($mdmEntityTypes)'
></v-mdm-reference-fields>

@include('masterdata::catalog.attributes._reference-fields')
