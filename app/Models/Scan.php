<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scan extends Model
{
    use HasFactory;

    protected $fillable = [
        'target_id', 'status', 'intrusive', 'module_runs',
        'score', 'grade', 'severity_counts', 'error',
        'started_at', 'finished_at',
    ];

    protected $casts = [
        'module_runs'     => 'array',
        'severity_counts' => 'array',
        'intrusive'       => 'boolean',
        'started_at'      => 'datetime',
        'finished_at'     => 'datetime',
    ];

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    public function durationSeconds(): ?int
    {
        if (! $this->started_at || ! $this->finished_at) {
            return null;
        }

        return $this->finished_at->diffInSeconds($this->started_at);
    }

    public function severityCount(string $severity): int
    {
        return (int) data_get($this->severity_counts, $severity, 0);
    }
}
