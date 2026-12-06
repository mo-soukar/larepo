<?php

namespace Soukar\Larepo\Services;

use Closure;

class RepositoryQueryService
{
    public function whereQuery($query, $whereFilters)
    {
        if (! is_iterable($whereFilters)) {
            return;
        }

        foreach ($whereFilters as $key => $value) {
            if (is_numeric($key)) {
                if ($value instanceof Closure) {
                    $query->where($value);

                    continue;
                }

                if (! is_array($value) || $value === []) {
                    continue;
                }

                if (array_is_list($value)) {
                    $query->where(...$value);

                    continue;
                }

                $this->whereQuery($query, $value);

                continue;
            }

            if ($this->isOperand($key)) {
                switch ($key) {
                    case 'and':
                        $this->applyCondition($query, 'where', $value);
                        break;
                    case 'or':
                        $this->applyCondition($query, 'orWhere', $value);
                        break;
                    case 'andGroup':
                        if (is_array($value) && $value !== []) {
                            $query->where(function ($q) use ($value) {
                                $this->whereQuery($q, $value);
                            });
                        }
                        break;
                    case 'orGroup':
                        if (is_array($value) && $value !== []) {
                            $query->orWhere(function ($q) use ($value) {
                                $this->whereQuery($q, $value);
                            });
                        }
                        break;
                }
            } else {
                $query->where($key, $value);
            }
        }
    }

    private function applyCondition($query, string $method, mixed $value): void
    {
        if ($value instanceof Closure) {
            $query->{$method}($value);

            return;
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        if (array_is_list($value)) {
            $query->{$method}(...$value);

            return;
        }

        foreach ($value as $column => $columnValue) {
            $query->{$method}($column, $columnValue);
        }
    }

    private function isOperand(int|string $key): bool
    {
        return in_array($key, ['and', 'or', 'andGroup', 'orGroup'], true);
    }
}
