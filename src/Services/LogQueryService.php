<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Services;

use Areeyah\LogLens\Models\LogEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LogQueryService
{
    protected Builder $query;
    protected array $filters = [];
    protected string $searchOperator = 'AND';

    public function __construct()
    {
        $this->resetQuery();
    }

    /**
     * Reset the query builder to start fresh.
     */
    public function resetQuery(): self
    {
        $this->query = LogEntry::query();
        $this->filters = [];
        return $this;
    }

    public function filterByLevel(string|array $levels): self
    {
        $this->query->level($levels);
        $this->filters['level'] = $levels;
        return $this;
    }

    public function filterByChannel(string|array $channels): self
    {
        $channels = is_array($channels) ? $channels : [$channels];
        $this->query->whereIn('channel', $channels);
        $this->filters['channel'] = $channels;
        return $this;
    }

    public function filterByContext(string $key, $value): self
    {
        $this->query->withContext($key, $value);
        $this->filters["context:{$key}"] = $value;
        return $this;
    }

    public function filterByContexts(array $contexts): self
    {
        foreach ($contexts as $key => $value) {
            $this->filterByContext($key, $value);
        }
        return $this;
    }

    public function filterByDateRange(?string $from = null, ?string $to = null): self
    {
        if ($from) {
            $this->query->where('created_at', '>=', $from);
        }
        if ($to) {
            $this->query->where('created_at', '<=', $to);
        }
        $this->filters['date_range'] = compact('from', 'to');
        return $this;
    }

    public function filterByRelativeTime(string $timeExpression): self
    {
        $this->query->where('created_at', '>=', now()->parse($timeExpression));
        $this->filters['relative_time'] = $timeExpression;
        return $this;
    }

    public function filterByResolutionStatus(?bool $resolved = null): self
    {
        if ($resolved === true) {
            $this->query->resolved();
        } elseif ($resolved === false) {
            $this->query->unresolved();
        }
        $this->filters['resolved'] = $resolved;
        return $this;
    }

    public function search(string $query, string $operator = 'AND'): self
    {
        $this->searchOperator = $operator;
        $this->query->search($query, $operator);
        $this->filters['search'] = $query;
        $this->filters['search_operator'] = $operator;
        return $this;
    }

    public function withContexts(array $keys = []): self
    {
        if (empty($keys)) {
            $this->query->with('contexts');
        } else {
            $this->query->with(['contexts' => function ($q) use ($keys) {
                $q->whereIn('key', $keys);
            }]);
        }
        return $this;
    }

    public function withResolution(): self
    {
        $this->query->with('resolution');
        return $this;
    }

    public function sortBy(string $column, string $direction = 'desc'): self
    {
        $allowed = ['created_at', 'level', 'resolved_at'];
        if (in_array($column, $allowed)) {
            $this->query->orderBy($column, $direction);
        }
        return $this;
    }

    public function paginate(int $perPage = 50): LengthAwarePaginator
    {
        return $this->query->paginate($perPage);
    }

    public function get(): Collection
    {
        return $this->query->get();
    }

    public function count(): int
    {
        return $this->query->count();
    }

    public function first(): ?LogEntry
    {
        return $this->query->first();
    }

    public function getQuery(): Builder
    {
        return $this->query;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }
}
