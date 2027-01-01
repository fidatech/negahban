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

    /**
     * One combined AI fix prompt for the whole report: a short header, then
     * every finding as a numbered block. Handy when the user wants a single
     * paste into Claude/ChatGPT to work through the lot.
     *
     * @param  iterable<Finding>  $findings
     */
    public function aggregateFixPrompt(iterable $findings): string
    {
        $host = $this->target?->host() ?? 'the site';
        $out = [];
        $out[] = 'You are a senior application security engineer. Below is a security scan report for '.$host
            .' ('.strtoupper((string) $this->grade).', score '.$this->score.'/100). '
            .'Fix every finding.';
        $out[] = 'For EACH finding: state the root cause in one line, then give the exact copy-paste-ready code or '
            .'config change and the file/place it goes. At the end, list everything to rotate, delete or re-scan. '
            .'Laravel/PHP on nginx or cPanel unless the evidence shows otherwise. No offensive/exploit code.';
        $out[] = '';

        $i = 1;
        foreach ($findings as $f) {
            $out[] = '================ FINDING '.$i.' ('.strtoupper($f->severity).') ================';
            $out[] = $f->title;
            if ($f->location) {
                $out[] = 'Where: '.$f->location;
            }
            if ($f->description) {
                $out[] = 'What is wrong: '.$f->description;
            }
            if ($f->evidence) {
                $out[] = 'Evidence: '.trim($f->evidence);
            }
            if ($f->remediation) {
                $out[] = 'Recommended fix: '.$f->remediation;
            }
            if ($f->reference) {
                $out[] = 'Reference: '.$f->reference;
            }
            $out[] = '';
            $i++;
        }

        return implode("\n", $out);
    }
}
