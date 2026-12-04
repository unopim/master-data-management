<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Support\Collection;
use Webkul\MasterDataManagement\Models\Hierarchy;
use Webkul\MasterDataManagement\Models\HierarchyNode;
use Webkul\MasterDataManagement\Models\Record;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\HierarchyNodeRepository;
use Webkul\MasterDataManagement\Repositories\HierarchyRepository;
use Webkul\MasterDataManagement\Repositories\RecordRepository;
use Webkul\User\Models\Admin;

/**
 * Shapes hierarchies for the admin pages and the API: a record's alternate placements and one level of a tree.
 */
class HierarchyPresenter
{
    /**
     * The most nodes one tree level lists.
     */
    public const int TREE_LIMIT = 100;

    public function __construct(
        protected HierarchyRepository $hierarchyRepository,
        protected HierarchyNodeRepository $hierarchyNodeRepository,
        protected RecordRepository $recordRepository,
        protected RecordPresenter $recordPresenter,
        protected EntityTypeRepository $entityTypeRepository,
    ) {}

    /**
     * The record's place in each alternate hierarchy of its entity type: the hierarchy, whether it is placed, the
     * ancestors the admin may see from the root down and the parent as the picker's initial option.
     *
     * Two queries cover every hierarchy: the record's nodes and the ancestor records.
     *
     * @return list<array{hierarchy: Hierarchy, placed: bool, trail: list<array{uuid: string, code: string, label: string}>, parent: array{id: string, label: string}}>
     */
    public function placements(Record $record, ?Admin $admin = null): array
    {
        $hierarchies = $this->hierarchyRepository->alternatesFor((int) $record->entity_type_id);

        if ($hierarchies->isEmpty()) {
            return [];
        }

        $nodes = $this->hierarchyNodeRepository->forRecords([(int) $record->id])->keyBy('hierarchy_id');

        $chains = $nodes->map(fn (HierarchyNode $node): array => $this->ancestorIds($node));

        $visible = $this->recordRepository->summaries($chains->flatten()->unique()->map(intval(...))->values()->all(), $admin);

        $type = (string) ($record->entityType?->name ?: $record->entityType?->code);

        return $hierarchies->map(function (Hierarchy $hierarchy) use ($nodes, $chains, $visible, $type): array {
            $node = $nodes->get($hierarchy->id);

            $trail = array_values(array_map(
                fn (int $id): array => ['uuid' => $visible[$id]['uuid'], 'code' => $visible[$id]['code'], 'label' => $visible[$id]['label']],
                array_filter($chains->get($hierarchy->id, []), fn (int $id): bool => isset($visible[$id])),
            ));

            return [
                'hierarchy' => $hierarchy,
                'placed'    => $node instanceof HierarchyNode,
                'trail'     => $trail,
                'parent'    => $this->parentOption($node?->parent_id, $visible, $type),
            ];
        })->values()->all();
    }

    /**
     * One level of a hierarchy tree that the admin may see, each node with its child count.
     *
     * A record may sit under ancestors of other entity types, which the hierarchy has no nodes for. Those show as
     * context rows above the records of the type, so the tree follows the same path as the record page. An ancestor
     * the admin may not see is skipped. The count of a context row is the number of rows it opens to.
     *
     * @return array{nodes: list<array{uuid: string, code: string, label: string, status: string, status_key: string, url: string, children: int, context: bool, type: string}>, limited: bool}
     */
    public function level(Hierarchy $hierarchy, ?Record $parent, ?Admin $admin = null): array
    {
        $hierarchyId = (int) $hierarchy->id;

        if ($parent instanceof Record && $this->hierarchyNodeRepository->nodeFor($hierarchyId, (int) $parent->id) !== null) {
            return $this->recordLevel($hierarchyId, $this->hierarchyNodeRepository->childrenOf($hierarchyId, (int) $parent->id, self::TREE_LIMIT), $admin);
        }

        $tops = $parent instanceof Record
            ? $this->hierarchyNodeRepository->rootsUnder($hierarchyId, (string) ($parent->path ?: '/'.$parent->id.'/'), self::TREE_LIMIT)
            : $this->hierarchyNodeRepository->rootsOf($hierarchyId, self::TREE_LIMIT);

        $chains = $tops->mapWithKeys(fn (HierarchyNode $node): array => [$node->record_id => $this->ancestorIds($node, $parent?->id)]);

        $ids = $chains->flatten()->merge($tops->pluck('record_id'))->unique()->map(intval(...))->values()->all();

        $visible = $this->recordRepository->summaries($ids, $admin);

        $steps = [];

        foreach ($tops as $node) {
            $chain = $chains->get($node->record_id, []);

            $contextId = collect($chain)->first(fn (int $id): bool => isset($visible[$id]));

            $stepId = $contextId ?? (int) $node->record_id;

            // What the row opens to: the next visible ancestor below it, or the top record itself.
            $next = $contextId === null
                ? null
                : (collect(array_slice($chain, (int) array_search($contextId, $chain, true) + 1))->first(fn (int $id): bool => isset($visible[$id])) ?? (int) $node->record_id);

            $steps[$stepId][$next ?? $stepId] = true;
        }

        $recordIds = array_values(array_filter(array_keys($steps), fn (int $id): bool => $id === (int) ($tops->firstWhere('record_id', $id)?->record_id ?? 0)));

        $counts = $this->hierarchyNodeRepository->childCounts($hierarchyId, $recordIds);

        $types = $this->typeNames(array_map(fn (int $id): int => $visible[$id]['entity_type_id'], array_filter(array_keys($steps), fn (int $id): bool => isset($visible[$id]) && ! in_array($id, $recordIds, true))));

        $nodes = [];

        foreach ($steps as $id => $count) {
            if (! isset($visible[$id])) {
                continue;
            }

            $nodes[] = in_array($id, $recordIds, true)
                ? $this->nodeRow($visible[$id], $counts[$id] ?? 0, false, '')
                : $this->nodeRow($visible[$id], count($count), true, $types[$visible[$id]['entity_type_id']] ?? '');
        }

        return ['nodes' => $nodes, 'limited' => $tops->count() >= self::TREE_LIMIT];
    }

    /**
     * The nodes of one level whose records the admin may see.
     *
     * @param  Collection<int, HierarchyNode>  $nodes
     * @return array{nodes: list<array<string, mixed>>, limited: bool}
     */
    protected function recordLevel(int $hierarchyId, Collection $nodes, ?Admin $admin): array
    {
        $visible = $this->recordRepository->summaries($nodes->pluck('record_id')->map(intval(...))->all(), $admin);

        $counts = $this->hierarchyNodeRepository->childCounts($hierarchyId, array_keys($visible));

        return [
            'nodes' => $nodes
                ->filter(fn (HierarchyNode $node): bool => isset($visible[$node->record_id]))
                ->map(fn (HierarchyNode $node): array => $this->nodeRow($visible[$node->record_id], $counts[$node->record_id] ?? 0, false, ''))
                ->values()
                ->all(),
            'limited' => $nodes->count() >= self::TREE_LIMIT,
        ];
    }

    /**
     * @param  array{id: int, uuid: string, code: string, label: string, status: string, entity_type_id: int, parent_id: ?int}  $record
     * @return array{uuid: string, code: string, label: string, status: string, status_key: string, url: string, children: int, context: bool, type: string}
     */
    protected function nodeRow(array $record, int $children, bool $context, string $type): array
    {
        return [
            'uuid'       => $record['uuid'],
            'code'       => $record['code'],
            'label'      => $record['label'],
            'status'     => $context ? '' : trans('masterdata::app.records.statuses.'.$record['status']),
            'status_key' => $context ? 'context' : (string) $record['status'],
            'url'        => route('admin.masterdata.records.edit', $record['uuid']),
            'children'   => $children,
            'context'    => $context,
            'type'       => $type,
        ];
    }

    /**
     * The display names of the entity types, keyed by id.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    protected function typeNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->entityTypeRepository->findWhereIn('id', array_values(array_unique($ids)))
            ->mapWithKeys(fn ($type): array => [(int) $type->id => (string) ($type->name ?: $type->code)])
            ->all();
    }

    /**
     * The hierarchies of the entity type as selector options, keyed by id.
     *
     * @param  Collection<int, Hierarchy>  $hierarchies
     * @return list<array{id: int, label: string}>
     */
    public function options(Collection $hierarchies): array
    {
        return $hierarchies->map(fn (Hierarchy $hierarchy): array => ['id' => (int) $hierarchy->id, 'label' => $hierarchy->displayLabel()])->values()->all();
    }

    /**
     * The picker option of a placement's parent: the root, the parent itself, or a neutral label for a parent the
     * admin may not see, which keeps its uuid so saving unchanged keeps it.
     *
     * @param  array<int, array{id: int, uuid: string, code: string, label: string, status: string, entity_type_id: int, parent_id: ?int}>  $visible
     * @return array{id: string, label: string}
     */
    protected function parentOption(?int $parentId, array $visible, string $type): array
    {
        if ($parentId === null) {
            return $this->recordPresenter->rootOption();
        }

        if (isset($visible[$parentId])) {
            $parent = $visible[$parentId];

            return ['id' => $parent['uuid'], 'label' => trans($parent['label'] === '' ? 'masterdata::app.records.option-label-no-label' : 'masterdata::app.records.option-label', [
                'code'  => $parent['code'],
                'label' => $parent['label'],
                'type'  => $type,
            ])];
        }

        $uuid = $this->recordRepository->hierarchyRow($parentId)?->uuid;

        return $uuid === null ? $this->recordPresenter->rootOption() : ['id' => (string) $uuid, 'label' => trans('masterdata::app.hierarchy.hidden-parent')];
    }

    /**
     * The record ids on the node's path above it, root first; with $after, only those below that ancestor.
     *
     * @return list<int>
     */
    protected function ancestorIds(HierarchyNode $node, ?int $after = null): array
    {
        $ids = array_values(array_diff(
            array_map(intval(...), array_filter(explode('/', (string) $node->path), is_numeric(...))),
            [(int) $node->record_id],
        ));

        if ($after === null) {
            return $ids;
        }

        $at = array_search($after, $ids, true);

        return $at === false ? $ids : array_slice($ids, $at + 1);
    }
}
