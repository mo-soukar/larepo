<?php

namespace Soukar\Larepo\Repositories;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Soukar\Larepo\Interfaces\DataObjectTransfer;
use Soukar\Larepo\Interfaces\RepositoryInterface;
use Soukar\Larepo\Services\DataLimitService;
use Soukar\Larepo\Services\RepositoryQueryService;

class Repository implements RepositoryInterface
{
    public function __construct(
        private Model $model,
    ) {
    }

    public function getWhere(
        array $whereFilters = [],
        array $whereInFilters = [],
        DataLimitService $dataLimit = new DataLimitService(),
        array $relations = [],
        array $whereHasRelations = [],
        array $whereDoesNotHaveRelations = [],
        array $orderBy = [],
        array $joins = [],
        array $select = [],
        array $scopes = []
    ): mixed {
        $query = $this->getWhereQuery(
            $whereFilters,
            $whereInFilters,
            $dataLimit,
            $relations,
            $whereHasRelations,
            $whereDoesNotHaveRelations,
            $orderBy,
            $joins,
            $select,
            $scopes
        );

        return $dataLimit->get($query);
    }

    public function getWhereQuery(
        array $whereFilters = [],
        array $whereInFilters = [],
        DataLimitService $dataLimit = new DataLimitService(),
        array $relations = [],
        array $whereHasRelations = [],
        array $whereDoesNotHaveRelations = [],
        array $orderBy = [],
        array $joins = [],
        array $select = [],
        array $scopes = []
    ): Builder|EloquentBuilder {
        $query = $this->model->newQuery();
        $repositoryQueryService = new RepositoryQueryService();
        $repositoryQueryService->whereQuery($query, $whereFilters);

        if (count($relations)) {
            $query->with($relations);
        }

        if (count($whereHasRelations)) {
            foreach ($whereHasRelations as $key => $value) {
                if (is_numeric($key)) {
                    $query->whereHas($value);
                } else {
                    $query->whereHas($key, $value);
                }
            }
        }

        if (count($whereDoesNotHaveRelations)) {
            foreach ($whereDoesNotHaveRelations as $key => $value) {
                if (is_numeric($key)) {
                    $query->whereDoesntHave($value);
                } else {
                    $query->whereDoesntHave($key, $value);
                }
            }
        }

        if (count($whereInFilters)) {
            foreach ($whereInFilters as $column => $search) {
                $query->whereIn($column, $search);
            }
        }

        if (count($joins)) {
            foreach ($joins as $tableToJoin) {
                $query->join(...$tableToJoin);
            }
        }

        if (count($select)) {
            $query->select($select);
        }

        if (count($scopes)) {
            foreach ($scopes as $key => $value) {
                if (is_numeric($key)) {
                    $query->{$value}();
                } else {
                    $query->{$key}(...(is_array($value) ? $value : [$value]));
                }
            }
        }

        foreach ($orderBy as $key => $column) {
            if (is_array($column)) {
                $query->orderBy(...$column);
            } elseif (is_string($key)) {
                $query->orderBy($key, $column);
            } else {
                $query->orderBy($column);
            }
        }

        return $query;
    }

    public function findById($id, array $relations = [])
    {
        return $this->model->newQuery()->with($relations)->find($id);
    }

    public function findWhere(array $whereFilters, array $relations = [])
    {
        return $this->getWhereQuery(
            whereFilters: $whereFilters,
            relations: $relations
        )->first();
    }

    public function add(array|DataObjectTransfer $data): Model
    {
        if ($data instanceof DataObjectTransfer) {
            $data = $data->toArray();
        }

        return $this->model->newQuery()->create($data);
    }

    public function update(array|DataObjectTransfer $data, $id): bool
    {
        if ($data instanceof DataObjectTransfer) {
            $data = $data->toArray();
        }

        if ($id instanceof Model) {
            return (bool) $id->update($data);
        }

        return (bool) $this->model->newQuery()
            ->where($this->model->getKeyName(), $id)
            ->update($data);
    }

    public function delete(Model|string $id, array $relationsToDelete = []): bool
    {
        $model = $id instanceof Model ? $id : $this->findById($id);

        if (! $model) {
            return false;
        }

        if (count($relationsToDelete)) {
            return (bool) $model->getConnection()->transaction(function () use ($model, $relationsToDelete) {
                foreach ($relationsToDelete as $relation) {
                    $model->{$relation}()->delete();
                }

                return (bool) $model->delete();
            });
        }

        return (bool) $model->delete();
    }

    public function getData(
        EloquentBuilder|Builder $query,
        DataLimitService $dataLimit
    ): Collection|\Illuminate\Support\Collection|LengthAwarePaginator {
        return $dataLimit->get($query);
    }
}
