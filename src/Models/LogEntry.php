<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LogEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'channel',
        'level',
        'level_name',
        'message',
        'exception_class',
        'exception_code',
        'file',
        'line',
        'trace_hash',
        'resolved_at',
        'resolved_by',
        'created_at',
    ];

    protected $casts = [
        'level' => 'integer',
        'line' => 'integer',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function contexts(): HasMany
    {
        return $this->hasMany(LogContext::class);
    }

    public function resolution(): HasOne
    {
        return $this->hasOne(LogResolution::class)->latest();
    }

    public function resolutions(): HasMany
    {
        return $this->hasMany(LogResolution::class);
    }

    public function scopeUnresolved($query)
    {
        return $query->whereNull('resolved_at');
    }

    public function scopeResolved($query)
    {
        return $query->whereNotNull('resolved_at');
    }

    public function scopeLevel($query, string|array $level)
    {
        $levels = is_array($level) ? $level : [$level];
        $levelInts = array_map(fn($l) => $this->levelToInt($l), $levels);
        return $query->whereIn('level', $levelInts);
    }

    public function scopeWithContext($query, string $key, $value)
    {
        return $query->whereHas('contexts', function ($q) use ($key, $value) {
            $q->where('key', $key)
              ->where('value', json_encode($value));
        });
    }

    public function scopeSearch($query, string $search, string $operator = 'AND')
    {
        $keywords = $this->parseSearchTerms($search);

        return $query->where(function ($q) use ($keywords, $operator) {
            $method = $operator === 'OR' ? 'orWhere' : 'where';
            $first = true;

            foreach ($keywords as $keyword) {
                $callback = function ($sq) use ($keyword) {
                    $sq->where('message', 'LIKE', "%{$keyword}%")
                       ->orWhere('exception_class', 'LIKE', "%{$keyword}%")
                       ->orWhere('file', 'LIKE', "%{$keyword}%");
                };

                if ($first || $operator === 'AND') {
                    $q->where($callback);
                } else {
                    $q->orWhere($callback);
                }
                $first = false;
            }
        });
    }

    public function markAsResolved(?int $userId = null, ?string $notes = null): self
    {
        $previousResolution = $this->resolved_at;

        DB::transaction(function () use ($userId, $notes, $previousResolution) {
            $this->update([
                'resolved_at' => now(),
                'resolved_by' => $userId,
            ]);

            $this->resolutions()->create([
                'user_id' => $userId,
                'user_type' => $userId ? 'user' : 'system',
                'resolution_notes' => $notes,
                'previous_resolution_at' => $previousResolution,
            ]);
        });

        return $this;
    }

    public function markAsUnresolved(): self
    {
        DB::transaction(function () {
            $this->update(['resolved_at' => null, 'resolved_by' => null]);
        });
        
        return $this;
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    protected function levelToInt(string $level): int
    {
        $levels = [
            'debug' => 0,
            'info' => 1,
            'notice' => 2,
            'warning' => 3,
            'error' => 4,
            'critical' => 5,
            'alert' => 6,
            'emergency' => 7,
        ];
        return $levels[strtolower($level)] ?? 0;
    }

    protected function parseSearchTerms(string $search): array
    {
        preg_match_all('/"([^"]+)"|\S+/', $search, $matches);
        return array_filter(array_map(function ($match) {
            return trim($match, '"');
        }, $matches[0]));
    }
}
