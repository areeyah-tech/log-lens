<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Console\Commands;

use Areeyah\LogLens\Models\LogEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Helper\ProgressBar;

class ArchiveOldLogsCommand extends Command
{
    protected $signature = 'log-lens:archive
                            {--days=30 : Archive logs older than this many days}
                            {--batch=1000 : Number of records to process per batch}
                            {--disk=s3 : Storage disk to use for archives}
                            {--dry-run : Show what would be archived without doing it}';

    protected $description = 'Archive old log entries to cold storage';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $batchSize = (int) $this->option('batch');
        $disk = $this->option('disk');
        $dryRun = $this->option('dry-run');
        
        $cutoffDate = now()->subDays($days);
        
        $this->info("Archiving logs older than {$days} days (before {$cutoffDate})...");
        
        if ($dryRun) {
            $count = LogEntry::where('created_at', '<', $cutoffDate)->count();
            $this->warn("[DRY RUN] Would archive {$count} log entries");
            return self::SUCCESS;
        }
        
        // Get total count
        $totalCount = LogEntry::where('created_at', '<', $cutoffDate)->count();
        
        if ($totalCount === 0) {
            $this->info('No logs to archive.');
            return self::SUCCESS;
        }
        
        $this->info("Found {$totalCount} logs to archive...");
        
        // Create archive filename with timestamp
        $archiveFileName = 'log-archive-' . now()->format('Y-m-d-His') . '.jsonl';
        $localPath = storage_path("app/temp/{$archiveFileName}");
        
        // Ensure temp directory exists
        if (!is_dir(dirname($localPath))) {
            mkdir(dirname($localPath), 0755, true);
        }
        
        $handle = fopen($localPath, 'w');
        $archivedCount = 0;
        $errorCount = 0;
        
        $progressBar = $this->output->createProgressBar($totalCount);
        $progressBar->start();
        
        // Process in chunks to avoid memory issues
        LogEntry::where('created_at', '<', $cutoffDate)
            ->with(['contexts', 'resolution'])
            ->chunkById($batchSize, function ($entries) use ($handle, &$archivedCount, &$errorCount, $progressBar) {
                foreach ($entries as $entry) {
                    try {
                        $data = [
                            'uuid' => $entry->uuid,
                            'channel' => $entry->channel,
                            'level' => $entry->level,
                            'level_name' => $entry->level_name,
                            'message' => $entry->message,
                            'exception_class' => $entry->exception_class,
                            'exception_code' => $entry->exception_code,
                            'file' => $entry->file,
                            'line' => $entry->line,
                            'trace_hash' => $entry->trace_hash,
                            'resolved_at' => $entry->resolved_at?->toIso8601String(),
                            'resolved_by' => $entry->resolved_by,
                            'created_at' => $entry->created_at->toIso8601String(),
                            'updated_at' => $entry->updated_at->toIso8601String(),
                            'contexts' => $entry->contexts->map(fn($c) => [
                                'key' => $c->key,
                                'value' => $c->value,
                            ])->toArray(),
                            'resolutions' => $entry->resolutions->map(fn($r) => [
                                'user_id' => $r->user_id,
                                'user_type' => $r->user_type,
                                'resolution_notes' => $r->resolution_notes,
                                'created_at' => $r->created_at->toIso8601String(),
                            ])->toArray(),
                        ];
                        
                        fwrite($handle, json_encode($data) . "\n");
                        $archivedCount++;
                    } catch (\Exception $e) {
                        $errorCount++;
                        \Log::error('Failed to archive log entry', [
                            'uuid' => $entry->uuid,
                            'error' => $e->getMessage(),
                        ]);
                    }
                    
                    $progressBar->advance();
                }
            });
        
        fclose($handle);
        $progressBar->finish();
        $this->newLine();
        
        // Upload to storage
        try {
            $storagePath = "log-lens/archives/{$archiveFileName}";
            Storage::disk($disk)->put($storagePath, file_get_contents($localPath));
            
            $fileSize = Storage::disk($disk)->size($storagePath);
            $this->info("Archive uploaded to {$disk}:{$storagePath}");
            $this->info("Archive size: " . $this->formatBytes($fileSize));
            
            // Clean up local file
            unlink($localPath);
            
        } catch (\Exception $e) {
            $this->error("Failed to upload archive: {$e->getMessage()}");
            // Keep local file for manual recovery
            $this->warn("Local archive preserved at: {$localPath}");
            return self::FAILURE;
        }
        
        // Delete archived records
        $this->info('Deleting archived records from database...');
        $deletedCount = 0;
        
        // Process deletion in chunks
        $progressBar = $this->output->createProgressBar($archivedCount);
        $progressBar->start();
        
        do {
            $uuids = LogEntry::where('created_at', '<', $cutoffDate)
                ->limit($batchSize)
                ->pluck('uuid');
            
            if ($uuids->isEmpty()) {
                break;
            }
            
            DB::transaction(function () use ($uuids, &$deletedCount) {
                // Delete contexts first (foreign key constraint)
                DB::table('log_contexts')
                    ->whereIn('log_entry_id', function ($query) use ($uuids) {
                        $query->select('id')
                            ->from('log_entries')
                            ->whereIn('uuid', $uuids);
                    })
                    ->delete();
                
                // Delete resolutions
                DB::table('log_resolutions')
                    ->whereIn('log_entry_id', function ($query) use ($uuids) {
                        $query->select('id')
                            ->from('log_entries')
                            ->whereIn('uuid', $uuids);
                    })
                    ->delete();
                
                // Delete entries
                $deleted = LogEntry::whereIn('uuid', $uuids)->delete();
                $deletedCount += $deleted;
            });
            
            $progressBar->setProgress($deletedCount);
        } while ($deletedCount < $archivedCount);
        
        $progressBar->finish();
        $this->newLine();
        
        $this->info("Archive complete!");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total processed', $totalCount],
                ['Archived', $archivedCount],
                ['Deleted from DB', $deletedCount],
                ['Errors', $errorCount],
                ['Archive location', "{$disk}:{$storagePath}"],
            ]
        );
        
        return self::SUCCESS;
    }
    
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;
        
        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes /= 1024;
            $unitIndex++;
        }
        
        return round($bytes, 2) . ' ' . $units[$unitIndex];
    }
}
