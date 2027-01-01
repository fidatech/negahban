<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;

class ScanController extends Controller
{
    /** Scan history + score trend for one target. */
    public function index(Target $target)
    {
        $this->authorizeOwner($target);

        $scans = $target->scans()
            ->where('status', 'completed')
            ->latest()
            ->paginate(20); // rule 18

        // Oldest-first score series for the trend sparkline.
        $trend = $target->scans()
            ->where('status', 'completed')
            ->latest()
            ->limit(30)
            ->get(['id', 'score', 'grade', 'created_at'])
            ->reverse()
            ->values();

        return view('scans.index', compact('target', 'scans', 'trend'));
    }

    public function show(Scan $scan)
    {
        $scan->load('target');
        $this->authorizeOwner($scan->target);

        // Findings grouped and ordered by severity.
        $findings = Finding::where('scan_id', $scan->id)
            ->orderBySeverity()
            ->get()
            ->groupBy('severity');

        // Which fingerprints are new vs. seen in the previous completed scan.
        $previous = $scan->target->scans()
            ->where('status', 'completed')
            ->where('id', '<', $scan->id)
            ->latest()
            ->first();

        $priorPrints = $previous
            ? Finding::where('scan_id', $previous->id)->pluck('fingerprint')->flip()
            : collect();

        return view('scans.show', compact('scan', 'findings', 'priorPrints'));
    }

    /** A user may only view scans of targets they own. */
    private function authorizeOwner(Target $target): void
    {
        abort_unless($target->user_id === request()->user()?->id, 403);
    }
}
