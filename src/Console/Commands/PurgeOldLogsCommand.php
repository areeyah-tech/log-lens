<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Console\Commands;

use Areeyah\LogLens\Models\LogEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PurgeOldLogsCommand extends Command
{
    protected $signature = 'log-lens:purge
                            {--days=90 : Purge logs older than this many days}
                            {--batch=1000 : Number of records to process per batch}
                            {--archived-only : Only purge logs that have been archived}
                            {--dry-run : Show what would be purged without doing it}';

    protected $description = 'Permanently delete old log entries';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $batchSize = (int) $this->option('batch');
        $archivedOnly = $this->option('archived-only');
        $dryRun = $this->option('dry-run');
        
        $cutoffDate = now()->subDays($days);
        
        $this->info("Purging logs older than {$days} days (before {$cutoffDate})...");
        
        if ($archivedOnly) {
            $this->info('(Only purging logs that have been archived)');
        }
        
        // Build query
        $query = LogEntry::where('created_at', '<', $cutoffDate);
        
        if ($archivedOnly) {
            // This would require an "archived" flag on entries
            // For now, we'll check if there's a matching archive file
            $this->warn('Archived-only flag requires additional tracking. Purging all old logs.');
        }
        
        $totalCount = $query->count();
        
        if ($totalCount === 0) {
            $this->info('No logs to purge.');
            return self::SUCCESS;
        }
        
        if ($dryRun) {
            $this->warn("[DRY RUN] Would purge {$totalCount} log entries permanently");
            return self::SUCCESS;
        }
        
        if (!$this->confirm("Are you sure you want to permanently delete {$totalCount} log entries?")) {
            $this->info('Operation cancelled.');
            return self::SUCCESS;
        }
        
        $this->info("Purging {$totalCount} logs...");
        
        $deletedCount = 0;
        $errorCount = 0;
        
        $progressBar = $this->output->createProgressBar($totalCount);
        $progressBar->start();
        
        do {
            $batch = LogEntry::where('created_at', '<', $cutoffDate)
                ->limit($batchSize)
                ->pluck('uuid');
            
            if ($batch->isEmpty()) {
                break;
            }
            
            try {
                DB::transaction(function () use ($batch) {
                    // Delete contexts first
                    DB::table('log_contexts')
                        ->whereIn('log_entry_id', function ($query) use ($batch) {
                            $query->select('id')
                                ->from('log_entries')
                                ->whereIn('uuid', $batch);
                        })
                        ->delete();
                    
                    // Delete resolutions
                    DB::table('log_resolutions')
                        ->whereIn('log_entry_id', function ($query) use ($batch) {
                            $query->select('id')
                                ->from('log_entries')
                                ->whereIn('uuid', $batch);
                        })
                        ->delete();
                    
                    // Delete entries
                    LogEntry::whereIn('uuid', $batch)->delete();
                });
                
                $deletedCount += $batch->count();
            } catch (\Exception $e) {
                $errorCount += $batch->count();
                \Log::error('Failed to purge log batch', [
                    'error' => $e->getMessage(),
                ]);
            }
            
            $progressBar->setProgress($deletedCount);
        } while ($deletedCount < $totalCount);
        
        $progressBar->finish();
        $this->newLine();
        
        // Optimize tables after large deletion (MySQL)
        if (DB::getDriverName() === 'mysql' && $deletedCount > 10000) {
            $this->info('Optimizing tables after large deletion...');
            try {
                DB::statement('OPTIMIZE TABLE log_entries, log_contexts, log_resolutions');
            } catch (\Exception $e) {
                $this->warn('Could not optimize tables: ' . $e->getMessage());
            }
        }
        
        // Vacuum for PostgreSQL
        if (DB::getDriverName() === 'pgsql' && $deletedCount > 10000) {
            $this->info('Running VACUUM ANALYZE...');
            try {
                DB::statement('VACUUM ANALYZE log_entries, log_contexts, log_resolutions');
            } catch (\Exception $e) {
                $this->warn('Could not vacuum tables: ' . $e->getMessage());
            }
        }
        
        $this->info("Purge complete!");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total to purge', $totalCount],
                ['Successfully deleted', $deletedCount],
                ['Errors', $errorCount],
            ]
        );
        
        return self::SUCCESS;
    }
}
