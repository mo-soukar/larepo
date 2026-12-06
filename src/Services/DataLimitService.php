<?php

namespace Soukar\Larepo\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

class DataLimitService
{
    public const ALL = 'all';
    public const PAGINATION = 'pagination';
    public const TAKE = 'take';

    public function __construct(
        private $limitType = self::PAGINATION,
        private $paginationPageName = null,
        private $paginationPageItemsCount = null,
        private $paginationPage = 1,
        private $takeItemsCount = null,
    ) {
        if (is_null($this->paginationPageName)) {
            $this->paginationPageName = config('larepo.data_limit.pagination.pageName', 'page') ?? 'page';
        }
        if (is_null($this->paginationPageItemsCount)) {
            $this->paginationPageItemsCount = config('larepo.data_limit.pagination.itemsCount', 10) ?? 10;
        }
        if (is_null($this->takeItemsCount)) {
            $this->takeItemsCount = config('larepo.data_limit.take.itemsCount', 10) ?? 10;
        }
    }

    public function get(QueryBuilder|EloquentBuilder $query)
    {
        return match ($this->limitType) {
            self::PAGINATION => $this->getPaginationItems($query),
            self::ALL => $this->getAllItems($query),
            self::TAKE => $this->getLimitedItems($query),
            default => throw new InvalidArgumentException("Unsupported data limit type [{$this->limitType}]."),
        };
    }

    private function getPaginationItems(QueryBuilder|EloquentBuilder $query)
    {
        return $query->paginate(
            perPage: $this->paginationPageItemsCount,
            pageName: $this->paginationPageName,
            page: $this->paginationPage
        );
    }

    private function getAllItems(QueryBuilder|EloquentBuilder $query)
    {
        return $query->get();
    }

    private function getLimitedItems(QueryBuilder|EloquentBuilder $query)
    {
        return $query->take($this->takeItemsCount)->get();
    }

    public function getCacheSuffix(): string
    {
        return match ($this->limitType) {
            self::PAGINATION => $this->getPaginationCacheSuffix(),
            self::ALL => $this->getAllCacheSuffix(),
            self::TAKE => $this->getLimitedCacheSuffix(),
            default => throw new InvalidArgumentException("Unsupported data limit type [{$this->limitType}]."),
        };
    }

    /**
     * @deprecated Use getCacheSuffix() instead.
     *
     * @return string
     */
    public function getCaheSuffix()
    {
        return $this->getCacheSuffix();
    }

    private function getPaginationCacheSuffix(): string
    {
        return '_' . md5(implode(':', [
            self::PAGINATION,
            (string) $this->paginationPage,
            (string) $this->paginationPageName,
            (string) $this->paginationPageItemsCount,
        ]));
    }

    private function getAllCacheSuffix(): string
    {
        return '_' . md5(self::ALL);
    }

    private function getLimitedCacheSuffix(): string
    {
        return '_' . md5(implode(':', [
            self::TAKE,
            (string) $this->takeItemsCount,
        ]));
    }
}
