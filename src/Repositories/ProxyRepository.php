<?php

namespace Soukar\Larepo\Repositories;

use BackedEnum;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use JsonSerializable;
use ReflectionFunction;
use Soukar\Larepo\Interfaces\DataObjectTransfer;
use Soukar\Larepo\Interfaces\RepositoryHasRelatedModels;
use Soukar\Larepo\Interfaces\RepositoryInterface;
use Soukar\Larepo\Interfaces\ShouldCache;
use Soukar\Larepo\Services\DataLimitService;
use Stringable;
use UnitEnum;

class ProxyRepository implements RepositoryInterface
{
    public function __construct(
        protected RepositoryInterface $repository,
        protected Model $model
    ) {}

    public function getWhere(
        array $whereFilters = [],
        array $whereInFilters = [],
        DataLimitService $dataLimit = new DataLimitService,
        array $relations = [],
        array $whereHasRelations = [],
        array $whereDoesNotHaveRelations = [],
        array $orderBy = [],
        array $joins = [],
        array $select = [],
        array $scopes = []
    ): mixed {
        $query = $this->repository->getWhereQuery(
            whereFilters: $whereFilters,
            whereInFilters: $whereInFilters,
            dataLimit: $dataLimit,
            relations: $relations,
            whereHasRelations: $whereHasRelations,
            whereDoesNotHaveRelations: $whereDoesNotHaveRelations,
            orderBy: $orderBy,
            joins: $joins,
            select: $select,
            scopes: $scopes
        );

        if ($this->shouldDoCache()) {
            $suffix = $dataLimit->getCacheSuffix()
                .'_'.$this->getRelationsCacheKey($relations)
                .'_'.$this->getScopesCacheKey($scopes);
            $cacheKey = $this->getCacheKey($query, $suffix);

            return $this->rememberCache(
                $cacheKey,
                fn () => $dataLimit->get($query)
            );
        }

        return $dataLimit->get($query);
    }

    public function findById($id, array $relations = [])
    {
        if ($this->shouldDoCache()) {
            $query = $this->model->newQuery()->whereKey($id);
            $suffix = 'id_'.$this->hashValue($id).'_'.$this->getRelationsCacheKey($relations);
            $cacheKey = $this->getCacheKey($query, $suffix);

            return $this->rememberCache(
                $cacheKey,
                fn () => $this->repository->findById($id, $relations)
            );
        }

        return $this->repository->findById($id, $relations);
    }

    public function findWhere(array $whereFilters, array $relations = [])
    {
        $query = $this->repository->getWhereQuery(
            whereFilters: $whereFilters,
            relations: $relations
        );

        if ($this->shouldDoCache()) {
            $suffix = '-resource_'.$this->getRelationsCacheKey($relations);
            $cacheKey = $this->getCacheKey($query, $suffix);

            return $this->rememberCache(
                $cacheKey,
                fn () => $query->first()
            );
        }

        return $query->first();
    }

    public function add(array|DataObjectTransfer $data): Model
    {
        $model = $this->repository->add($data);

        if ($this->shouldDoCache()) {
            $this->flushCache();
        }

        return $model;
    }

    public function update(array|DataObjectTransfer $data, $id): bool
    {
        $updated = $this->repository->update($data, $id);

        if ($this->shouldDoCache()) {
            $this->flushCache();
        }

        return $updated;
    }

    public function delete($id, array $relationsToDelete = []): bool
    {
        $deleted = $this->repository->delete($id, $relationsToDelete);

        if ($deleted && $this->shouldDoCache()) {
            $this->flushCache();
        }

        return $deleted;
    }

    public function getWhereQuery(
        array $whereFilters = [],
        array $whereInFilters = [],
        DataLimitService $dataLimit = new DataLimitService,
        array $relations = [],
        array $whereHasRelations = [],
        array $whereDoesNotHaveRelations = [],
        array $orderBy = [],
        array $joins = [],
        array $select = [],
        array $scopes = []
    ): Builder|EloquentBuilder {
        return $this->repository->getWhereQuery(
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
    }

    public function getData(
        EloquentBuilder|Builder $query,
        DataLimitService $dataLimit
    ): Collection|\Illuminate\Support\Collection|LengthAwarePaginator {
        if ($this->shouldDoCache()) {
            $eagerLoads = $query instanceof EloquentBuilder ? $query->getEagerLoads() : [];
            $suffix = $dataLimit->getCacheSuffix().'_'.$this->getRelationsCacheKey($eagerLoads);

            return $this->rememberCache(
                $this->getCacheKey($query, $suffix),
                fn () => $this->repository->getData($query, $dataLimit)
            );
        }

        return $this->repository->getData($query, $dataLimit);
    }

    /**
     * @return void
     */
    public function flushCache()
    {
        if (! $this->supportsTags()) {
            return;
        }

        $tags = [
            $this->getCacheTag(),
        ];

        if ($this->repository instanceof RepositoryHasRelatedModels) {
            foreach ($this->repository->getRelatedModels() as $modelClass) {
                $tags[] = $this->getCacheTag($modelClass);
            }
        }

        $this->cacheStore()->tags($tags)->flush();
    }

    public function __call(string $method, array $arguments): mixed
    {
        return $this->repository->{$method}(...$arguments);
    }

    private function shouldDoCache(): bool
    {
        return $this->repository instanceof ShouldCache
            && (bool) config('larepo.cache.enabled', true)
            && $this->supportsTags();
    }

    private function cacheStore(): CacheRepository
    {
        $store = config('larepo.cache.store');

        return $store ? Cache::store($store) : Cache::store();
    }

    private function supportsTags(): bool
    {
        return $this->cacheStore()->getStore() instanceof TaggableStore;
    }

    private function rememberCache(string $cacheKey, Closure $callback): mixed
    {
        $taggedCache = $this->cacheStore()->tags([$this->getCacheTag()]);
        $ttl = config('larepo.cache.ttl');

        if ($ttl instanceof DateTimeInterface || $ttl instanceof DateInterval) {
            return $taggedCache->remember($cacheKey, $ttl, $callback);
        }

        if ($ttl !== null && $ttl !== '' && is_numeric($ttl)) {
            $seconds = (int) $ttl;

            return $seconds > 0
                ? $taggedCache->remember($cacheKey, $seconds, $callback)
                : $callback();
        }

        return $taggedCache->rememberForever($cacheKey, $callback);
    }

    private function getCacheTag($modelClass = null): string
    {
        $target = $modelClass ?? $this->model;

        if (config('larepo.cache.use_fqcn_tags', false)) {
            return is_object($target) ? $target::class : (string) $target;
        }

        return class_basename($target);
    }

    private function getCacheKey(Builder|EloquentBuilder $query, string $cacheSuffix): string
    {
        $sql = $query->toRawSql();
        $cacheTag = $this->getCacheTag();

        return $cacheTag.'_'.md5($sql).'_'.md5($cacheSuffix);
    }

    private function getRelationsCacheKey(array $relations): string
    {
        $parts = [];

        foreach ($relations as $index => $value) {
            if (is_numeric($index)) {
                $parts[] = (string) $value;
            } else {
                $parts[] = $index.'='.$this->hashValue($value);
            }
        }

        return md5(implode('|', $parts));
    }

    private function getScopesCacheKey(array $scopes): string
    {
        $parts = [];

        foreach ($scopes as $index => $scope) {
            if (is_numeric($index)) {
                $parts[] = $this->hashValue($scope);
            } else {
                $parts[] = $index.'='.$this->hashValue($scope);
            }
        }

        return md5(implode('|', $parts));
    }

    private function hashValue(mixed $value, array $seen = []): string
    {
        if ($value instanceof Closure) {
            $ref = new ReflectionFunction($value);
            $staticVars = [];
            foreach ($ref->getStaticVariables() as $varName => $varValue) {
                $staticVars[$varName] = $this->hashValue($varValue, $seen);
            }

            return 'closure:'.$ref->getFileName().':'.$ref->getStartLine().':'.$ref->getEndLine().':'.json_encode($staticVars);
        }

        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $k => $v) {
                $normalized[$k] = $this->hashValue($v, $seen);
            }

            return 'array:'.json_encode($normalized);
        }

        if (is_object($value)) {
            $objectId = spl_object_id($value);
            if (isset($seen[$objectId])) {
                return 'ref:'.$value::class.':'.$seen[$objectId];
            }
            $seen[$objectId] = count($seen) + 1;

            if ($value instanceof UnitEnum) {
                return 'enum:'.$value::class.':'.($value instanceof BackedEnum ? (string) $value->value : $value->name);
            }
            if ($value instanceof Model) {
                if ($value->exists || $value->getKey() !== null) {
                    return 'model:'.$value::class.':'.(string) $value->getKey();
                }

                return 'model:'.$value::class.':'.$this->hashValue($value->getAttributes(), $seen);
            }
            if ($value instanceof DateTimeInterface) {
                return 'datetime:'.$value::class.':'.$value->format('U.uP');
            }
            if ($value instanceof DataObjectTransfer) {
                return 'dto:'.$value::class.':'.$this->hashValue($value->toArray(), $seen);
            }
            if ($value instanceof Arrayable) {
                return 'arrayable:'.$value::class.':'.$this->hashValue($value->toArray(), $seen);
            }
            if ($value instanceof JsonSerializable) {
                return 'json:'.$value::class.':'.json_encode($value);
            }
            if ($value instanceof Stringable) {
                return 'obj:'.$value::class.':'.(string) $value;
            }

            $normalized = [];
            foreach (get_mangled_object_vars($value) as $k => $v) {
                $normalized[$k] = $this->hashValue($v, $seen);
            }

            return 'obj:'.$value::class.':'.json_encode($normalized);
        }

        return gettype($value).':'.var_export($value, true);
    }
}
