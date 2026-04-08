<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogResolution extends Model
{
    use HasFactory;

    protected $fillable = [
        'log_entry_id',
        'user_id',
        'user_type',
        'resolution_notes',
        'previous_resolution_at',
    ];

    protected $casts = [
        'previous_resolution_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function logEntry(): BelongsTo
    {
        return $this->belongsTo(LogEntry::class);
    }
}
