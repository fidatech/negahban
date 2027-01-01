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
        'reference', 'fingerprint',
    ];

    public const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low', 'info'];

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
}
