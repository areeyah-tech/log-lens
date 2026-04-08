<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Http\Controllers;

use Areeyah\LogLens\Jobs\BulkResolveJob;
use Areeyah\LogLens\Models\LogContext;
use Areeyah\LogLens\Models\LogEntry;
use Areeyah\LogLens\Services\LogQueryService;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LogController
{
    private const MAX_PER_PAGE = 1000;
    private const DEFAULT_PER_PAGE = 50;
    private const CACHE_TTL = 300; // 5 minutes

    public function __construct(
        private LogQueryService $queryService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level' => 'nullable|string|max:255',
            'channel' => 'nullable|string|max:255',
            'context' => 'nullable|string|max:1000',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'search' => 'nullable|string|max:500',
            'operator' => ['nullable', Rule::in(['AND', 'OR'])],
            'resolved' => 'nullable|in:true,false',
            'withContexts' => 'nullable|in:true,false',
            'withResolution' => 'nullable|in:true,false',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:' . self::MAX_PER_PAGE,
        ]);

        $query = $this->queryService->resetQuery();

        if ($request->has('level')) {
            $levels = explode(',', $request->get('level'));
            $query->filterByLevel($levels);
        }

        if ($request->has('channel')) {
            $query->filterByChannel($request->get('channel'));
        }

        if ($request->has('context')) {
            $contexts = json_decode($request->get('context'), true) ?? [];
            if (is_array($contexts)) {
                $query->filterByContexts($contexts);
            }
        }

        if ($request->has('from')) {
            $query->filterByDateRange($request->get('from'), $request->get('to'));
        }

        if ($request->has('search')) {
            $query->search($request->get('search'), $request->get('operator', 'AND'));
        }

        if ($request->get('resolved') === 'true') {
            $query->filterByResolutionStatus(true);
        } elseif ($request->get('resolved') === 'false') {
            $query->filterByResolutionStatus(false);
        }

        if ($request->get('withContexts') === 'true') {
            $query->withContexts();
        }

        if ($request->get('withResolution') === 'true') {
            $query->withResolution();
        }

        $page = (int) $request->get('page', 1);
        $perPage = min(
            (int) $request->get('per_page', self::DEFAULT_PER_PAGE),
            self::MAX_PER_PAGE
        );

        $results = $query->paginate($perPage);

        return response()->json($results);
    }

    public function show(string $uuid): JsonResponse
    {
        $cacheKey = "log_entry:{$uuid}";
        
        $entry = Cache::remember($cacheKey, 60, function () use ($uuid) {
            return LogEntry::with(['contexts', 'resolution'])->where('uuid', $uuid)->first();
        });

        if (!$entry) {
            return response()->json(['error' => 'Log entry not found'], 404);
        }

        return response()->json($entry);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|max:500',
            'operator' => ['nullable', Rule::in(['AND', 'OR'])],
            'options' => 'nullable|array',
        ]);

        $cacheKey = 'log_search:' . md5(serialize($validated));
        
        $results = Cache::remember($cacheKey, 30, function () use ($validated) {
            $query = $this->queryService->resetQuery()
                ->search($validated['query'], $validated['operator'] ?? 'AND');
            return $query->get();
        });

        return response()->json([
            'data' => $results,
            'count' => $results->count(),
        ]);
    }

    public function contextValues(string $key): JsonResponse
    {
        $cacheKey = "context_values:{$key}";
        
        $values = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($key) {
            return LogContext::where('key', $key)
                ->select('value')
                ->distinct()
                ->limit(1000)
                ->pluck('value');
        });

        return response()->json([
            'key' => $key,
            'values' => $values,
        ]);
    }

    public function resolve(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'resolver' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
        ]);

        $entry = LogEntry::where('uuid', $uuid)->first();

        if (!$entry) {
            return response()->json(['error' => 'Log entry not found'], 404);
        }

        try {
            DB::transaction(function () use ($entry, $validated) {
                $entry->markAsResolved(
                    userId: $validated['resolver'] ? 1 : null,
                    notes: $validated['notes'] ?? null
                );
            });
            
            // Clear cache
            Cache::forget("log_entry:{$uuid}");
            Cache::tags(['log_stats'])->flush();
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to resolve log'], 500);
        }

        return response()->json($entry->fresh(['resolution']));
    }

    public function unresolve(string $uuid): JsonResponse
    {
        $entry = LogEntry::where('uuid', $uuid)->first();

        if (!$entry) {
            return response()->json(['error' => 'Log entry not found'], 404);
        }

        try {
            DB::transaction(function () use ($entry) {
                $entry->markAsUnresolved();
            });
            
            Cache::forget("log_entry:{$uuid}");
            Cache::tags(['log_stats'])->flush();
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to unresolve log'], 500);
        }

        return response()->json($entry->fresh());
    }

    public function bulkResolve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filter' => 'required|array',
            'filter.level' => 'nullable|array',
            'filter.level.*' => 'string',
            'filter.channel' => 'nullable|array',
            'filter.channel.*' => 'string',
            'resolver' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'async' => 'nullable|boolean',
        ]);

        $async = $validated['async'] ?? config('log-lens.queue.enabled', true);

        // If async is enabled, dispatch to queue
        if ($async) {
            $job = new BulkResolveJob(
                filters: $validated['filter'],
                resolver: $validated['resolver'] ?? null,
                notes: $validated['notes'] ?? null,
                chunkSize: 100
            );

            $connection = config('log-lens.queue.connection');
            $queue = config('log-lens.queue.queue');

            if ($connection) {
                $job->onConnection($connection);
            }
            if ($queue) {
                $job->onQueue($queue);
            }

            dispatch($job);

            return response()->json([
                'message' => 'Bulk resolve job dispatched',
                'job_id' => $job->job?->uuid(),
                'status' => 'queued',
            ]);
        }

        // Synchronous processing
        $query = $this->queryService->resetQuery();

        if (isset($validated['filter']['level'])) {
            $query->filterByLevel($validated['filter']['level']);
        }

        if (isset($validated['filter']['channel'])) {
            $query->filterByChannel($validated['filter']['channel']);
        }

        $count = 0;
        $errors = [];
        
        $query->getQuery()->chunkById(100, function ($entries) use (&$count, $validated, &$errors) {
            foreach ($entries as $entry) {
                try {
                    DB::transaction(function () use ($entry, $validated) {
                        $entry->markAsResolved(
                            userId: $validated['resolver'] ? 1 : null,
                            notes: $validated['notes'] ?? null
                        );
                    });
                    $count++;
                } catch (\Exception $e) {
                    $errors[] = $entry->uuid;
                }
            }
        });

        // Clear stats cache
        Cache::tags(['log_stats'])->flush();

        return response()->json([
            'resolved' => $count,
            'errors' => $errors,
            'error_count' => count($errors),
        ]);
    }

    public function aggregateByLevel(): JsonResponse
    {
        $cacheKey = 'aggregate_by_level';
        
        $results = Cache::tags(['log_stats'])->remember($cacheKey, self::CACHE_TTL, function () {
            return LogEntry::select('level_name', DB::raw('COUNT(*) as count'))
                ->groupBy('level_name')
                ->get()
                ->map(function ($item) {
                    return [
                        'key' => $item->level_name,
                        'count' => $item->count,
                    ];
                });
        });

        return response()->json($results);
    }

    public function aggregateByTrace(): JsonResponse
    {
        $validated = request()->validate([
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);
        
        $limit = $validated['limit'] ?? 100;
        $cacheKey = 'aggregate_by_trace:' . $limit;
        
        $results = Cache::tags(['log_stats'])->remember($cacheKey, self::CACHE_TTL, function () use ($limit) {
            return LogEntry::whereNotNull('trace_hash')
                ->select(
                    'trace_hash',
                    DB::raw('COUNT(*) as occurrence_count'),
                    DB::raw('MIN(created_at) as first_occurrence'),
                    DB::raw('MAX(created_at) as last_occurrence')
                )
                ->groupBy('trace_hash')
                ->orderByDesc('occurrence_count')
                ->limit($limit)
                ->get();
        });

        return response()->json($results);
    }

    public function aggregateByContext(string $key): JsonResponse
    {
        $validated = request()->validate([
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);
        
        $limit = $validated['limit'] ?? 100;
        $cacheKey = "aggregate_by_context:{$key}:" . $limit;
        
        $results = Cache::tags(['log_stats'])->remember($cacheKey, self::CACHE_TTL, function () use ($key, $limit) {
            // Use SQL aggregation instead of loading all entries
            return DB::table('log_entries')
                ->join('log_contexts', 'log_entries.id', '=', 'log_contexts.log_entry_id')
                ->where('log_contexts.key', $key)
                ->select(
                    'log_contexts.value',
                    DB::raw('COUNT(*) as count'),
                    DB::raw('MIN(log_entries.created_at) as first_occurrence'),
                    DB::raw('MAX(log_entries.created_at) as last_occurrence')
                )
                ->groupBy('log_contexts.value')
                ->orderByDesc('count')
                ->limit($limit)
                ->get()
                ->map(function ($item) {
                    return [
                        'key' => json_decode($item->value),
                        'count' => $item->count,
                        'first_occurrence' => $item->first_occurrence,
                        'last_occurrence' => $item->last_occurrence,
                    ];
                });
        });

        return response()->json($results);
    }

    public function export(Request $request): Response|StreamedResponse
    {
        $validated = $request->validate([
            'filter' => 'nullable|array',
            'filter.level' => 'nullable|array',
            'filter.channel' => 'nullable|array',
            'format' => ['required', Rule::in(['json', 'csv', 'ndjson'])],
        ]);

        $query = $this->queryService->resetQuery();

        if (isset($validated['filter']['level'])) {
            $query->filterByLevel($validated['filter']['level']);
        }

        $format = $validated['format'];
        $contentType = match ($format) {
            'json', 'ndjson' => 'application/json',
            'csv' => 'text/csv',
        };
        $extension = $format === 'ndjson' ? 'json' : $format;
        $filename = "logs-" . now()->format('Y-m-d-His') . ".{$extension}";

        // Stream response for large datasets
        return response()->stream(function () use ($query, $format) {
            $this->streamExport($query, $format);
        }, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Accel-Buffering' => 'no', // Disable Nginx buffering
        ]);
    }

    private function streamExport($queryService, string $format): void
    {
        $chunkSize = 1000;
        
        if ($format === 'json') {
            echo "[\n";
            $first = true;
        }
        
        $queryService->getQuery()->chunkById($chunkSize, function ($entries) use ($format, &$first) {
            foreach ($entries as $entry) {
                $data = [
                    'timestamp' => $entry->created_at?->toIso8601String(),
                    'level' => $entry->level_name,
                    'channel' => $entry->channel,
                    'message' => $entry->message,
                    'resolved' => $entry->isResolved(),
                    'contexts' => $entry->contexts->pluck('value', 'key')->toArray(),
                ];
                
                match ($format) {
                    'json' => $this->outputJsonChunk($data, $first),
                    'ndjson' => $this->outputNdjsonChunk($data),
                    'csv' => $this->outputCsvChunk($data),
                };
            }
        });
        
        if ($format === 'json') {
            echo "\n]";
        }
        
        if ($format === 'csv') {
            // Reset CSV headers for next export
            $this->csvHeadersOutput = false;
        }
    }

    private bool $csvHeadersOutput = false;
    
    private function outputJsonChunk(array $data, bool &$first): void
    {
        if (!$first) {
            echo ",\n";
        }
        $first = false;
        echo json_encode($data, JSON_PRETTY_PRINT);
        flush();
    }
    
    private function outputNdjsonChunk(array $data): void
    {
        echo json_encode($data) . "\n";
        flush();
    }
    
    private function outputCsvChunk(array $data): void
    {
        if (!$this->csvHeadersOutput) {
            echo implode(',', array_keys($data)) . "\n";
            $this->csvHeadersOutput = true;
        }
        
        $row = [
            $data['timestamp'],
            $data['level'],
            $data['channel'],
            $this->escapeCsvField($data['message']),
            $data['resolved'] ? 'yes' : 'no',
            $this->escapeCsvField(json_encode($data['contexts'])),
        ];
        
        echo implode(',', $row) . "\n";
        flush();
    }
    
    private function escapeCsvField(string $field): string
    {
        // Prevent CSV injection and escape properly
        $field = str_replace(["\r", "\n"], [' ', ' '], $field);
        
        if (str_contains($field, ',') || str_contains($field, '"') || str_starts_with($field, '=')) {
            $field = '"' . str_replace('"', '""', $field) . '"';
        }
        
        // Prefix formulas to prevent CSV injection
        if (str_starts_with($field, '=') || str_starts_with($field, '+') || str_starts_with($field, '-') || str_starts_with($field, '@')) {
            $field = "'" . $field;
        }
        
        return $field;
    }

    public function summaryStats(): JsonResponse
    {
        $cacheKey = 'summary_stats';
        
        $stats = Cache::tags(['log_stats'])->remember($cacheKey, 60, function () {
            $total = LogEntry::count();
            $resolved = LogEntry::resolved()->count();
            $unresolved = LogEntry::unresolved()->count();

            $byLevel = LogEntry::select('level_name', DB::raw('COUNT(*) as count'))
                ->groupBy('level_name')
                ->pluck('count', 'level_name');

            $byChannel = LogEntry::select('channel', DB::raw('COUNT(*) as count'))
                ->groupBy('channel')
                ->pluck('count', 'channel');

            // Calculate trends (last 24h vs previous 24h)
            $last24h = LogEntry::where('created_at', '>=', now()->subDay())->count();
            $previous24h = LogEntry::whereBetween('created_at', [
                now()->subDays(2),
                now()->subDay()
            ])->count();
            
            $trend = $previous24h > 0 
                ? round((($last24h - $previous24h) / $previous24h) * 100, 1)
                : 0;

            return [
                'total' => $total,
                'byLevel' => $byLevel,
                'byChannel' => $byChannel,
                'resolved' => $resolved,
                'unresolved' => $unresolved,
                'trends' => [
                    'last_24h' => $last24h,
                    'trend_percentage' => $trend,
                ],
            ];
        });

        return response()->json($stats);
    }
}
