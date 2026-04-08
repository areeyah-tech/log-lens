<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class LogContext extends Model
{
    use HasFactory;

    protected $fillable = [
        'log_entry_id',
        'key',
        'value',
        'value_hash',
    ];

    protected $casts = [
        'value' => 'json',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($model) {
            // Compute hash for databases that don't support virtual columns
            if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'pgsql') {
                $model->value_hash = md5(json_encode($model->value));
            }
        });

        static::updating(function ($model) {
            // Recompute hash if value changes
            if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'pgsql') {
                $model->value_hash = md5(json_encode($model->value));
            }
        });
    }

    public function logEntry(): BelongsTo
    {
        return $this->belongsTo(LogEntry::class);
    }
}
