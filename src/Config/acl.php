<?php

return [
    [
        'key'             => 'masterdata',
        'name'            => 'masterdata::app.acl.master-data',
        'module'          => 'mdm',
        'route'           => 'admin.masterdata.dashboard.index',
        'also_authorizes' => [
            'admin.masterdata.dashboard.cards',
            'admin.masterdata.icons.file',
        ],
        'sort'            => 4,
    ], [
        'key'   => 'masterdata.entity_types',
        'name'  => 'masterdata::app.acl.entity-types.index',
        'route' => 'admin.masterdata.entity_types.index',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.entity_types.create',
        'name'  => 'masterdata::app.acl.entity-types.create',
        'route' => 'admin.masterdata.entity_types.create',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.entity_types.create',
        'name'  => 'masterdata::app.acl.entity-types.create',
        'route' => 'admin.masterdata.entity_types.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.entity_types.model_export',
        'name'  => 'masterdata::app.model-transfer.acl.export',
        'route' => 'admin.masterdata.model_transfer.export',
        'sort'  => 5,
    ], [
        'key'             => 'masterdata.entity_types.model_import',
        'name'            => 'masterdata::app.model-transfer.acl.import',
        'route'           => 'admin.masterdata.model_transfer.import',
        'also_authorizes' => ['admin.masterdata.model_transfer.report'],
        'sort'            => 6,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.entity_types.edit',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.entity_types.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.entity_types.permissions.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.entity_types.publish',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.fields.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.fields.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.fields.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.fields.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.relation_types.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.relation_types.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.relation_types.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.relation_types.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.match_rules.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.match_rules.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.match_rules.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.match_rules.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.survivorship_rules.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.survivorship_rules.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.survivorship_rules.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.survivorship_rules.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.hierarchies.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.hierarchies.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.hierarchies.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.hierarchies.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.validation_rules.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.validation_rules.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.validation_rules.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.validation_rules.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.field_transforms.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.field_transforms.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.field_transforms.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.entity_types.edit',
        'name'  => 'masterdata::app.acl.entity-types.edit',
        'route' => 'admin.masterdata.field_transforms.destroy',
        'sort'  => 2,
    ], [
        'key'  => 'masterdata.entity_types.governance',
        'name' => 'masterdata::app.acl.entity-types.governance',
        'sort' => 4,
    ], [
        'key'   => 'masterdata.entity_types.templates',
        'name'  => 'masterdata::app.acl.entity-types.templates',
        'route' => 'admin.masterdata.templates.install',
        'sort'  => 5,
    ], [
        'key'             => 'masterdata.entity_types.delete',
        'name'            => 'masterdata::app.acl.entity-types.delete',
        'route'           => 'admin.masterdata.entity_types.destroy',
        'also_authorizes' => ['admin.masterdata.entity_types.mass_delete'],
        'sort'            => 3,
    ], [
        'key'   => 'masterdata.records',
        'name'  => 'masterdata::app.acl.records.index',
        'route' => 'admin.masterdata.records.index',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.view',
        'name'  => 'masterdata::app.acl.records.view',
        'route' => 'admin.masterdata.records.edit',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.records.view',
        'name'  => 'masterdata::app.acl.records.view',
        'route' => 'admin.masterdata.records.graph',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.records',
        'name'  => 'masterdata::app.acl.records.index',
        'route' => 'admin.masterdata.records.options',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records',
        'name'  => 'masterdata::app.acl.records.index',
        'route' => 'admin.masterdata.exports.filters.entity_types',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records',
        'name'  => 'masterdata::app.acl.records.index',
        'route' => 'admin.masterdata.records.tree',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records',
        'name'  => 'masterdata::app.acl.records.index',
        'route' => 'admin.masterdata.records.tree.nodes',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.create',
        'name'  => 'masterdata::app.acl.records.create',
        'route' => 'admin.masterdata.records.create',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.records.create',
        'name'  => 'masterdata::app.acl.records.create',
        'route' => 'admin.masterdata.records.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.update',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.hierarchy.update',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.hierarchies.options',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.hierarchies.update',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.hierarchies.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.delete',
        'name'  => 'masterdata::app.acl.records.delete',
        'route' => 'admin.masterdata.records.retire',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.records.delete',
        'name'  => 'masterdata::app.acl.records.delete',
        'route' => 'admin.masterdata.records.reactivate',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.records.delete',
        'name'  => 'masterdata::app.acl.records.delete',
        'route' => 'admin.masterdata.records.mass_retire',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.records.erase',
        'name'  => 'masterdata::app.acl.records.erase',
        'route' => 'admin.masterdata.records.erase',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.records.merge',
        'name'  => 'masterdata::app.acl.records.merge',
        'route' => 'admin.masterdata.records.merge.create',
        'sort'  => 5,
    ], [
        'key'   => 'masterdata.records.merge',
        'name'  => 'masterdata::app.acl.records.merge',
        'route' => 'admin.masterdata.records.merge.options',
        'sort'  => 5,
    ], [
        'key'   => 'masterdata.records.merge',
        'name'  => 'masterdata::app.acl.records.merge',
        'route' => 'admin.masterdata.records.merge.store',
        'sort'  => 5,
    ], [
        'key'   => 'masterdata.records.merge',
        'name'  => 'masterdata::app.acl.records.merge',
        'route' => 'admin.masterdata.records.merge.destroy',
        'sort'  => 5,
    ], [
        'key'  => 'masterdata.records.approve',
        'name' => 'masterdata::app.acl.records.approve',
        'sort' => 6,
    ], [
        'key'   => 'masterdata.icons',
        'name'  => 'masterdata::app.acl.icons.index',
        'route' => 'admin.masterdata.icons.index',
        'sort'  => 9,
    ], [
        'key'   => 'masterdata.icons.create',
        'name'  => 'masterdata::app.acl.icons.create',
        'route' => 'admin.masterdata.icons.create',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.icons.create',
        'name'  => 'masterdata::app.acl.icons.create',
        'route' => 'admin.masterdata.icons.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.icons.edit',
        'name'  => 'masterdata::app.acl.icons.edit',
        'route' => 'admin.masterdata.icons.edit',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.icons.edit',
        'name'  => 'masterdata::app.acl.icons.edit',
        'route' => 'admin.masterdata.icons.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.icons.delete',
        'name'  => 'masterdata::app.acl.icons.delete',
        'route' => 'admin.masterdata.icons.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.access',
        'name'  => 'masterdata::app.access.acl.index',
        'route' => 'admin.masterdata.access.index',
        'sort'  => 10,
    ], [
        'key'   => 'masterdata.access',
        'name'  => 'masterdata::app.access.acl.index',
        'route' => 'admin.masterdata.access.options',
        'sort'  => 10,
    ], [
        'key'   => 'masterdata.access.create',
        'name'  => 'masterdata::app.access.acl.create',
        'route' => 'admin.masterdata.access.create',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.access.create',
        'name'  => 'masterdata::app.access.acl.create',
        'route' => 'admin.masterdata.access.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.access.edit',
        'name'  => 'masterdata::app.access.acl.edit',
        'route' => 'admin.masterdata.access.edit',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.access.edit',
        'name'  => 'masterdata::app.access.acl.edit',
        'route' => 'admin.masterdata.access.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.access.delete',
        'name'  => 'masterdata::app.access.acl.delete',
        'route' => 'admin.masterdata.access.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.source_systems',
        'name'  => 'masterdata::app.acl.source-systems.index',
        'route' => 'admin.masterdata.source_systems.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.source_systems.create',
        'name'  => 'masterdata::app.acl.source-systems.create',
        'route' => 'admin.masterdata.source_systems.create',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.source_systems.create',
        'name'  => 'masterdata::app.acl.source-systems.create',
        'route' => 'admin.masterdata.source_systems.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.source_systems.edit',
        'name'  => 'masterdata::app.acl.source-systems.edit',
        'route' => 'admin.masterdata.source_systems.edit',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.source_systems.edit',
        'name'  => 'masterdata::app.acl.source-systems.edit',
        'route' => 'admin.masterdata.source_systems.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.source_systems.delete',
        'name'  => 'masterdata::app.acl.source-systems.delete',
        'route' => 'admin.masterdata.source_systems.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.code_lists',
        'name'  => 'masterdata::app.acl.code-lists.index',
        'route' => 'admin.masterdata.code_lists.index',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.code_lists.create',
        'name'  => 'masterdata::app.acl.code-lists.create',
        'route' => 'admin.masterdata.code_lists.create',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.code_lists.create',
        'name'  => 'masterdata::app.acl.code-lists.create',
        'route' => 'admin.masterdata.code_lists.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.code_lists.edit',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.code_lists.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.sync',
        'name'  => 'masterdata::app.acl.code-lists.sync',
        'route' => 'admin.masterdata.code_lists.sync',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.code_lists.attribute_options',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.code_lists.versions.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.code_lists.versions.publish',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.codes.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.codes.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.codes.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.codes.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.aliases.index',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.aliases.store',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.aliases.update',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.edit',
        'name'  => 'masterdata::app.acl.code-lists.edit',
        'route' => 'admin.masterdata.aliases.destroy',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.code_lists.delete',
        'name'  => 'masterdata::app.acl.code-lists.delete',
        'route' => 'admin.masterdata.code_lists.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.xrefs.store',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.records.edit',
        'name'  => 'masterdata::app.acl.records.edit',
        'route' => 'admin.masterdata.records.xrefs.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'masterdata.matching',
        'name'  => 'masterdata::app.acl.matching.index',
        'route' => 'admin.masterdata.matching.index',
        'sort'  => 5,
    ], [
        'key'   => 'masterdata.matching',
        'name'  => 'masterdata::app.acl.matching.index',
        'route' => 'admin.masterdata.matching.show',
        'sort'  => 5,
    ], [
        'key'   => 'masterdata.matching.create',
        'name'  => 'masterdata::app.acl.matching.create',
        'route' => 'admin.masterdata.matching.store',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.matching.edit',
        'name'  => 'masterdata::app.acl.matching.edit',
        'route' => 'admin.masterdata.matching.accept',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.matching.edit',
        'name'  => 'masterdata::app.acl.matching.edit',
        'route' => 'admin.masterdata.matching.create_record',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.matching.edit',
        'name'  => 'masterdata::app.acl.matching.edit',
        'route' => 'admin.masterdata.matching.reject',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.crosswalk',
        'name'  => 'masterdata::app.acl.crosswalk.index',
        'route' => 'admin.masterdata.crosswalk.index',
        'sort'  => 6,
    ], [
        'key'   => 'masterdata.quality',
        'name'  => 'masterdata::app.acl.quality.index',
        'route' => 'admin.masterdata.quality.index',
        'sort'  => 7,
    ], [
        'key'   => 'masterdata.quality.scan',
        'name'  => 'masterdata::app.acl.quality.scan',
        'route' => 'admin.masterdata.quality.scan',
        'sort'  => 1,
    ], [
        'key'   => 'masterdata.quality.resolve',
        'name'  => 'masterdata::app.acl.quality.resolve',
        'route' => 'admin.masterdata.quality.issues.resolve',
        'sort'  => 2,
    ], [
        'key'   => 'masterdata.quality.resolve',
        'name'  => 'masterdata::app.acl.quality.resolve',
        'route' => 'admin.masterdata.quality.issues.ignore',
        'sort'  => 2,
    ], [
        'key'             => 'masterdata.quality_dashboard',
        'name'            => 'masterdata::app.quality-dashboard.acl',
        'route'           => 'admin.masterdata.quality_dashboard.index',
        'also_authorizes' => [
            'admin.masterdata.quality_dashboard.cards',
            'admin.masterdata.quality_dashboard.trend',
        ],
        'sort'            => 7,
    ], [
        'key'   => 'masterdata.approvals',
        'name'  => 'masterdata::app.acl.approvals.index',
        'route' => 'admin.masterdata.approvals.index',
        'sort'  => 8,
    ], [
        'key'   => 'masterdata.approvals',
        'name'  => 'masterdata::app.acl.approvals.index',
        'route' => 'admin.masterdata.approvals.show',
        'sort'  => 8,
    ], [
        'key'   => 'masterdata.approvals',
        'name'  => 'masterdata::app.acl.approvals.index',
        'route' => 'admin.masterdata.approvals.file',
        'sort'  => 8,
    ], [
        'key'   => 'masterdata.approvals',
        'name'  => 'masterdata::app.acl.approvals.index',
        'route' => 'admin.masterdata.approvals.approve',
        'sort'  => 8,
    ], [
        'key'   => 'masterdata.approvals',
        'name'  => 'masterdata::app.acl.approvals.index',
        'route' => 'admin.masterdata.approvals.reject',
        'sort'  => 8,
    ], [
        'key'   => 'masterdata',
        'name'  => 'masterdata::app.acl.master-data',
        'route' => 'admin.masterdata.code_lists.options',
        'sort'  => 4,
    ], [
        'key'   => 'masterdata',
        'name'  => 'masterdata::app.acl.master-data',
        'route' => 'admin.masterdata.source_systems.options',
        'sort'  => 4,
    ],
];
