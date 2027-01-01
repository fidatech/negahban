<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Target extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'url', 'environment', 'repo_url', 'repo_ref',
        'authorized_at', 'authorized_by', 'enabled_modules', 'is_active',
        'scan_frequency', 'last_auto_scan_at', 'scan_depth',
    ];

    protected $casts = [
        'enabled_modules'   => 'array',
        'authorized_at'     => 'datetime',
        'is_active'         => 'boolean',
        'last_auto_scan_at' => 'datetime',
    ];

    public const FREQUENCIES = ['off', 'daily', 'weekly'];

    public const DEPTHS = ['quick', 'standard', 'deep'];

    /** Heavy modules each depth leaves out (fast → thorough). */
    public const DEPTH_EXCLUDES = [
        'quick'    => ['nuclei', 'zap_active', 'lighthouse'],
        'standard' => ['zap_active', 'lighthouse'],
        'deep'     => [],
    ];

    /** Is this target due for an automatic scan right now? */
    public function isDueForAutoScan(): bool
    {
        if (! $this->is_active || ! in_array($this->scan_frequency, ['daily', 'weekly'], true)) {
            return false;
        }
        if (is_null($this->last_auto_scan_at)) {
            return true;
        }

        $interval = $this->scan_frequency === 'daily' ? 1 : 7;

        return $this->last_auto_scan_at->lte(now()->subDays($interval));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    public function latestScan(): ?Scan
    {
        return $this->scans()
            ->where('status', 'completed')
            ->latest()
            ->first();
    }

    /**
     * Whether intrusive (active/aggressive) modules may run against this
     * target. The operator must have attested ownership, and production
     * targets need an explicit opt-in recorded in enabled_modules.
     */
    public function canRunIntrusive(): bool
    {
        if (is_null($this->authorized_at)) {
            return false;
        }

        // Active/exploit-grade modules are owner-only. A shared instance must
        // never let a friend point aggressive probes at an arbitrary site, so
        // only targets owned by an admin may run intrusive modules at all.
        if (! optional($this->user)->isAdmin()) {
            return false;
        }

        // Staging is always fair game once authorized.
        if ($this->environment === 'staging') {
            return true;
        }

        // Production requires the operator to have explicitly enabled at
        // least one active module — never on by default.
        return collect($this->enabled_modules ?? [])
            ->contains(fn ($slug) => data_get(config("negahban.modules.$slug"), 'intrusive') === true);
    }

    /**
     * Resolve the module slugs that should actually run, honouring the
     * authorization gate. Intrusive modules are silently dropped when the
     * target is not cleared for them.
     */
    public function resolvedModules(): array
    {
        $all = config('negahban.modules');

        // Which modules the operator selected (toggles). Null/empty = all.
        $requested = $this->enabled_modules ?: array_keys($all);

        $canIntrude = $this->canRunIntrusive();
        $depth = in_array($this->scan_depth, self::DEPTHS, true) ? $this->scan_depth : 'standard';
        $depthExcluded = self::DEPTH_EXCLUDES[$depth] ?? [];

        return collect($requested)
            ->filter(fn ($slug) => ($all[$slug] ?? null) !== null)
            // Drop heavy modules the chosen scan depth leaves out.
            ->reject(fn ($slug) => in_array($slug, $depthExcluded, true))
            // Drop intrusive modules unless this target is cleared for them.
            ->reject(function ($slug) use ($canIntrude, $all) {
                $intrusive = data_get($all[$slug], 'intrusive') === true;

                return $intrusive && ! $canIntrude;
            })
            ->values()
            ->all();
    }

    public function host(): string
    {
        return parse_url($this->url, PHP_URL_HOST) ?: $this->url;
    }
}
