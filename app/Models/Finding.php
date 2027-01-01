<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Finding extends Model
{
    use HasFactory;

    protected $fillable = [
        'scan_id', 'target_id', 'module', 'severity', 'title',
        'description', 'evidence', 'remediation', 'location',
        'reference', 'fingerprint', 'status', 'status_note',
    ];

    public const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low', 'info'];

    public const STATUSES = ['open', 'resolved', 'ignored', 'false_positive'];

    /** Statuses that mean "don't bother me about this again". */
    public const DISMISSED = ['resolved', 'ignored', 'false_positive'];

    public function isDismissed(): bool
    {
        return in_array($this->status, self::DISMISSED, true);
    }

    public function statusLabel(): string
    {
        return [
            'open'           => 'Open',
            'resolved'       => 'Resolved',
            'ignored'        => 'Ignored',
            'false_positive' => 'False positive',
        ][$this->status] ?? 'Open';
    }

    /**
     * Order by severity, most severe first, in a DB-portable way (MySQL's
     * FIELD() does not exist on SQLite). Uses a CASE expression that both
     * engines understand.
     */
    public function scopeOrderBySeverity($query)
    {
        $case = 'CASE severity';
        foreach (self::SEVERITY_ORDER as $i => $sev) {
            $case .= " WHEN '{$sev}' THEN {$i}";
        }
        $case .= ' ELSE 99 END';

        return $query->orderByRaw($case);
    }

    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function severityRank(): int
    {
        $i = array_search($this->severity, self::SEVERITY_ORDER, true);

        return $i === false ? 99 : $i;
    }

    /**
     * Build a copy-paste prompt the user can hand to an AI coding assistant
     * (Claude, ChatGPT, …) to actually fix this finding. It packs everything
     * the assistant needs — what, where, the evidence and the recommended
     * remediation — plus a clear ask for copy-ready changes.
     */
    public function fixPrompt(?Target $target = null): string
    {
        $target ??= $this->target;
        $host = $target?->host() ?? ($this->location ?: 'the site');

        $lines = [];
        $lines[] = 'You are a senior application security engineer. Fix the security finding below in my project.';
        $lines[] = '';
        $lines[] = 'Target: '.($target?->name ? $target->name.' ('.$host.')' : $host);
        $lines[] = 'Finding: '.$this->title;
        $lines[] = 'Severity: '.strtoupper($this->severity);
        if ($this->reference) {
            $lines[] = 'Reference: '.$this->reference;
        }
        $lines[] = '';
        if ($this->description) {
            $lines[] = 'What is wrong:';
            $lines[] = $this->description;
            $lines[] = '';
        }
        if ($this->location) {
            $lines[] = 'Where: '.$this->location;
            $lines[] = '';
        }
        if ($this->evidence) {
            $lines[] = 'Evidence:';
            $lines[] = trim($this->evidence);
            $lines[] = '';
        }
        if ($this->remediation) {
            $lines[] = 'Recommended fix (starting point):';
            $lines[] = $this->remediation;
            $lines[] = '';
        }
        $lines[] = 'Please:';
        $lines[] = '1. Briefly explain the root cause.';
        $lines[] = '2. Give the exact, copy-paste-ready code or server-config change to fix it, and name the file or place it goes.';
        $lines[] = '3. List anything I must rotate, invalidate, delete, or re-scan afterwards.';
        $lines[] = 'If this is a Laravel/PHP app on nginx or cPanel, give steps for that stack; otherwise adapt to what the evidence shows. Do not introduce new vulnerabilities, and do not include any offensive/exploit code.';

        return implode("\n", $lines);
    }
}
