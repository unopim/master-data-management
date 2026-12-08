<?php

namespace Webkul\MasterDataManagement\Http\Controllers\Admin;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\MasterDataManagement\Enums\TrendRange;
use Webkul\MasterDataManagement\Http\Controllers\Concerns\ResolvesAdmin;
use Webkul\MasterDataManagement\Http\Requests\QualityDashboardRequest;
use Webkul\MasterDataManagement\Models\EntityType;
use Webkul\MasterDataManagement\Quality\StewardWorkload;
use Webkul\MasterDataManagement\Quality\TrendChart;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\QualitySnapshotRepository;
use Webkul\MasterDataManagement\Security\AccessGrantResolver;
use Webkul\MasterDataManagement\Security\EntityTypePermissions;
use Webkul\User\Models\Admin;

/**
 * The data quality dashboard: the latest snapshot of each entity type with its change since the one before, the
 * trend of one type and the open tasks waiting on each steward.
 *
 * Snapshots aggregate a whole entity type, so a scoped type's scorecard and trend are shown only to admins whose
 * access is not limited to subtrees; its steward tasks are still counted within the admin's grants.
 */
class QualityDashboardController extends Controller
{
    use ResolvesAdmin;

    /**
     * Seconds an admin's steward workload stays cached.
     */
    protected const int CACHE_TTL = 60;

    /**
     * Scorecards loaded per batch.
     */
    protected const int PER_PAGE = 12;

    public function __construct(
        protected EntityTypeRepository $entityTypeRepository,
        protected QualitySnapshotRepository $qualitySnapshotRepository,
        protected StewardWorkload $stewardWorkload,
    ) {}

    /**
     * Display the dashboard with its first batch of scorecards; the scoped permission services are method-injected
     * because a controller instance can outlive a request.
     */
    public function index(QualityDashboardRequest $request, EntityTypePermissions $entityTypePermissions, AccessGrantResolver $accessGrantResolver): View
    {
        $admin = $this->admin() ?? abort(403);

        $visibleIds = $entityTypePermissions->visibleEntityTypeIds($admin);

        $hiddenIds = $this->hiddenIds($admin, $accessGrantResolver);

        $range = $request->range();

        $selected = ($request->entityTypeId() === null ? null : $this->entityTypeRepository->firstActive($visibleIds, $hiddenIds, $request->entityTypeId()))
            ?? $this->entityTypeRepository->firstActive($visibleIds, $hiddenIds);

        return view('masterdata::quality-dashboard.index', [
            ...$this->cardData($this->entityTypeRepository->pageOfActive($visibleIds, $hiddenIds, '', 1, self::PER_PAGE), $selected?->id, $range),
            ...$this->trendData($selected, $range),
            'workload' => Cache::remember(
                'masterdata.quality_dashboard.workload.'.$admin->id,
                self::CACHE_TTL,
                fn (): array => $this->stewardWorkload->forAdmin($admin, $visibleIds, Date::now()),
            ),
        ]);
    }

    /**
     * A further batch of scorecards, optionally narrowed by a search.
     */
    public function cards(QualityDashboardRequest $request, EntityTypePermissions $entityTypePermissions, AccessGrantResolver $accessGrantResolver): JsonResponse
    {
        $admin = $this->admin() ?? abort(403);

        $types = $this->entityTypeRepository->pageOfActive(
            $entityTypePermissions->visibleEntityTypeIds($admin),
            $this->hiddenIds($admin, $accessGrantResolver),
            $request->search(),
            $request->pageNumber(),
            self::PER_PAGE,
        );

        return new JsonResponse([
            'html'     => $types->isEmpty() ? '' : view('masterdata::quality-dashboard._cards', $this->cardData($types, $request->entityTypeId(), $request->range()))->render(),
            'has_more' => $types->hasMorePages(),
        ]);
    }

    /**
     * The trend panel of one entity type.
     */
    public function trend(QualityDashboardRequest $request, EntityTypePermissions $entityTypePermissions, AccessGrantResolver $accessGrantResolver): JsonResponse
    {
        $admin = $this->admin() ?? abort(403);

        abort_if($request->entityTypeId() === null, 404);

        $type = $this->entityTypeRepository->firstActive(
            $entityTypePermissions->visibleEntityTypeIds($admin),
            $this->hiddenIds($admin, $accessGrantResolver),
            $request->entityTypeId(),
        ) ?? abort(404);

        return new JsonResponse([
            'html' => view('masterdata::quality-dashboard._trend', $this->trendData($type, $request->range()))->render(),
        ]);
    }

    /**
     * The entity types whose whole-type figures the admin may not see.
     *
     * @return list<int>
     */
    protected function hiddenIds(Admin $admin, AccessGrantResolver $accessGrantResolver): array
    {
        return $accessGrantResolver->bypasses($admin) ? [] : $accessGrantResolver->scopedEntityTypeIds();
    }

    /**
     * @return array<string, mixed>
     */
    protected function cardData(Paginator $types, ?int $selectedId, TrendRange $range): array
    {
        $items = collect($types->items());

        return [
            'types'      => $items,
            'hasMore'    => $types->hasMorePages(),
            'scorecards' => $this->qualitySnapshotRepository->latestWithPrevious($items->map(fn (EntityType $type): int => (int) $type->id)->all()),
            'selectedId' => $selectedId,
            'range'      => $range,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function trendData(?EntityType $selected, TrendRange $range): array
    {
        return [
            'selected' => $selected,
            'range'    => $range,
            'ranges'   => TrendRange::cases(),
            'chart'    => new TrendChart($selected === null ? [] : $this->qualitySnapshotRepository->trend((int) $selected->id, Date::today()->subDays($range->value - 1))),
        ];
    }
}
