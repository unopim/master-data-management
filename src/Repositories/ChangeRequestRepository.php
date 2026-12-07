<?php

namespace Webkul\MasterDataManagement\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;
use Webkul\Core\Eloquent\Repository;
use Webkul\MasterDataManagement\Contracts\ChangeRequest;
use Webkul\MasterDataManagement\Enums\ChangeRequestStatus;
use Webkul\MasterDataManagement\Events\ChangeRequestBatchSubmitted;
use Webkul\MasterDataManagement\Models\ChangeRequest as ChangeRequestModel;

class ChangeRequestRepository extends Repository
{
    /**
     * Get model class name.
     */
    public function model(): string
    {
        return ChangeRequest::class;
    }

    /**
     * Find a change request under a row lock; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?ChangeRequestModel
    {
        return $this->model->newQuery()->lockForUpdate()->find($id);
    }

    /**
     * The latest change requests of a record, newest first, with the admins who asked and decided.
     *
     * @return Collection<int, ChangeRequestModel>
     */
    public function latestForRecord(int $recordId, int $limit): Collection
    {
        return $this->model->newQuery()
            ->with(['requester:id,name', 'decider:id,name'])
            ->where('record_id', $recordId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The oldest pending change request of a record, if any.
     */
    public function firstPendingForRecord(int $recordId): ?ChangeRequestModel
    {
        return $this->model->newQuery()
            ->where('record_id', $recordId)
            ->where('status', ChangeRequestStatus::Pending->value)
            ->orderBy('id')
            ->first();
    }

    /**
     * The pending change requests one import run or mass action held, read in chunks, with what deciding them needs.
     *
     * @return LazyCollection<int, ChangeRequestModel>
     */
    public function pendingInBatch(string $batch): LazyCollection
    {
        return $this->model->newQuery()
            ->with(['entityType', 'record', 'parent'])
            ->where('status', ChangeRequestStatus::Pending->value)
            ->where('context->'.ChangeRequestBatchSubmitted::CONTEXT_KEY, $batch)
            ->lazyById();
    }

    /**
     * Whether one import run or mass action still has pending change requests.
     */
    public function hasPendingInBatch(string $batch): bool
    {
        return $this->model->newQuery()
            ->where('status', ChangeRequestStatus::Pending->value)
            ->where('context->'.ChangeRequestBatchSubmitted::CONTEXT_KEY, $batch)
            ->exists();
    }

    /**
     * Count the pending change requests of a record.
     */
    public function pendingCountForRecord(int $recordId): int
    {
        return $this->model->newQuery()
            ->where('record_id', $recordId)
            ->where('status', ChangeRequestStatus::Pending->value)
            ->count();
    }

    /**
     * Clear the record snapshots, input and comments of every change request on the records.
     *
     * @param  list<int>  $recordIds
     */
    public function eraseForRecords(array $recordIds): void
    {
        $this->model->newQuery()
            ->whereIn('record_id', $recordIds)
            ->toBase()
            ->update(['before' => '[]', 'after' => '[]', 'input' => '[]', 'comment' => null]);
    }

    /**
     * The stored value snapshots of the change requests of the records.
     *
     * @param  list<int>  $recordIds
     * @return list<array<string, mixed>>
     */
    public function valuesForRecords(array $recordIds): array
    {
        return $this->model->newQuery()
            ->whereIn('record_id', $recordIds)
            ->toBase()
            ->get(['before', 'after', 'input'])
            ->map(fn (object $row): array => (array) $row)
            ->all();
    }
}
