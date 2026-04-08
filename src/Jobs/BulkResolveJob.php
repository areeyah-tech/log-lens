<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Jobs;

use Areeyah\LogLens\Services\LogQueryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BulkResolveJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public array $filters;
    public ?string $resolver;
    public ?string $notes;
    public int $chunkSize;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 600; // 10 minutes

    /**
     * Create a new job instance.
     */
    public function __construct(
        array $filters,
        ?string $resolver = null,
        ?string $notes = null,
        int $chunkSize = 100
    ) {
        $this->filters = $filters;
        $this->resolver = $resolver;
        $this->notes = $notes;
        $this->chunkSize = $chunkSize;
    }

    /**
     * Execute the job.
     */
    public function handle(LogQueryService $queryService): void
    {
        $query = $queryService->resetQuery();

        if (isset($this->filters['level'])) {
            $query->filterByLevel($this->filters['level']);
        }

        if (isset($this->filters['channel'])) {
            $query->filterByChannel($this->filters['channel']);
        }

        if (isset($this->filters['resolved'])) {
            $query->filterByResolutionStatus($this->filters['resolved']);
        }

        $count = 0;
        $errors = [];

        $query->getQuery()->chunkById($this->chunkSize, function ($entries) use (&$count, &$errors) {
            foreach ($entries as $entry) {
                try {
                    DB::transaction(function () use ($entry) {
                        $entry->markAsResolved(
                            userId: $this->resolver ? 1 : null,
                            notes: $this->notes
                        );
                    });
                    $count++;
                } catch (\Exception $e) {
                    $errors[] = [
                        'uuid' => $entry->uuid,
                        'error' => $e->getMessage(),
                    ];
                    Log::error('Bulk resolve failed for entry', [
                        'uuid' => $entry->uuid,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        // Clear stats cache
        Cache::tags(['log_stats'])->flush();

        // Log completion
        Log::info('Bulk resolve job completed', [
            'resolved' => $count,
            'errors' => count($errors),
        ]);

        // Store result for retrieval (optional - could be stored in cache or DB)
        $jobId = $this->job->uuid();
        Cache::put("bulk_resolve_result:{$jobId}", [
            'resolved' => $count,
            'errors' => $errors,
            'completed_at' => now()->toIso8601String(),
        ], 3600); // 1 hour
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Bulk resolve job failed', [
            'error' => $exception->getMessage(),
            'filters' => $this->filters,
        ]);
    }
}
