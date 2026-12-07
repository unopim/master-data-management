<?php

namespace Webkul\MasterDataManagement\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\MasterDataManagement\Http\Controllers\Concerns\ResolvesAdmin;
use Webkul\MasterDataManagement\Http\Requests\DashboardCardsRequest;
use Webkul\MasterDataManagement\Models\EntityType;
use Webkul\MasterDataManagement\Repositories\EntityTypeRepository;
use Webkul\MasterDataManagement\Repositories\RecordRepository;
use Webkul\MasterDataManagement\Security\EntityTypePermissions;
use Webkul\MasterDataManagement\Services\EntityTypePlacement;
use Webkul\User\Models\Admin;

class DashboardController extends Controller
{
    use ResolvesAdmin;

    /**
     * Record cards loaded per batch.
     */
    protected const PER_PAGE = 24;

    /**
     * Seconds a role's record counts stay cached.
     */
    protected const COUNTS_TTL = 60;

    public function __construct(
        protected EntityTypeRepository $entityTypeRepository,
        protected RecordRepository $recordRepository,
    ) {}

    /**
     * The cache key of one role's dashboard record counts.
     */
    public static function countsCacheKey(int|string|null $roleId): string
    {
        return 'masterdata.dashboard.counts.'.$roleId;
    }

    /**
     * Send the Master Data root to the records dashboard, which lives under `records` so the menu marks only
     * record pages as part of it.
     */
    public function home(): RedirectResponse
    {
        return to_route('admin.masterdata.dashboard.index');
    }

    /**
     * Display the first batch of the active entity types the admin may view, in display order, with their placement
     * and record counts.
     *
     * Counts are cached per role, since roles share the same visible entity types. The scoped
     * permissions are method-injected because a controller instance can outlive a request.
     */
    public function index(EntityTypePermissions $entityTypePermissions, EntityTypePlacement $entityTypePlacement): View
    {
        abort_unless(bouncer()->hasPermission('masterdata'), 403);

        $admin = $this->admin() ?? abort(403);

        return view('masterdata::dashboard.index', $this->cardData($admin, $entityTypePermissions, $entityTypePlacement, '', 1));
    }

    /**
     * A further batch of record cards, optionally narrowed by a search.
     */
    public function cards(DashboardCardsRequest $request, EntityTypePermissions $entityTypePermissions, EntityTypePlacement $entityTypePlacement): JsonResponse
    {
        $admin = $this->admin() ?? abort(403);

        $data = $this->cardData($admin, $entityTypePermissions, $entityTypePlacement, $request->search(), $request->pageNumber());

        return new JsonResponse([
            'html'     => $data['entityTypes']->isEmpty() ? '' : view('masterdata::dashboard._cards', $data)->render(),
            'has_more' => $data['hasMore'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function cardData(Admin $admin, EntityTypePermissions $entityTypePermissions, EntityTypePlacement $entityTypePlacement, string $search, int $page): array
    {
        $visibleIds = $entityTypePermissions->visibleEntityTypeIds($admin);

        $paginator = $this->entityTypeRepository->pageOfActive($visibleIds, [], $search, $page, self::PER_PAGE);

        $entityTypes = collect($paginator->items());

        return [
            'entityTypes' => $entityTypes,
            'hasMore'     => $paginator->hasMorePages(),
            'placements'  => $entityTypePlacement->labels($entityTypes),
            'counts'      => $this->counts($admin, $visibleIds, $entityTypes->map(fn (EntityType $type): int => (int) $type->id)->all()),
        ];
    }

    /**
     * Record counts per entity type: unscoped types are cached per role, scoped types are counted live within the
     * subtrees the admin may see, since grants differ per admin and a role-wide cache would leak the full total.
     *
     * @param  list<int>|null  $visibleIds  Null when every entity type is visible.
     * @param  list<int>  $shownIds  The entity types on the batch; only these are returned.
     * @return array<int, int>
     */
    protected function counts(Admin $admin, ?array $visibleIds, array $shownIds): array
    {
        $allScopedIds = $this->entityTypeRepository->scopedIds();
        $openIds = $visibleIds === null ? null : array_values(array_diff($visibleIds, $allScopedIds));

        $counts = Cache::remember(
            self::countsCacheKey($admin->role_id),
            self::COUNTS_TTL,
            fn (): array => $this->recordRepository->countsByEntityType($openIds)
        );

        $counts = array_intersect_key($counts, array_flip($shownIds));

        foreach (array_intersect($shownIds, $allScopedIds) as $entityTypeId) {
            $counts[$entityTypeId] = $this->recordRepository->scopedQuery($entityTypeId, $admin)->count();
        }

        return $counts;
    }
}
