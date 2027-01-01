<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\Target;

class DashboardController extends Controller
{
    public function index()
    {
        // Fleet overview — each target with its latest completed scan.
        $targets = Target::where('is_active', true)
            ->with(['scans' => fn ($q) => $q->where('status', 'completed')->latest()->limit(1)])
            ->orderBy('name')
            ->get()
            ->map(function (Target $t) {
                $t->setRelation('latest', $t->scans->first());

                return $t;
            });

        // Fleet-wide severity roll-up from the most recent scan of each target.
        $fleet = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($targets as $t) {
            foreach ($fleet as $sev => $_) {
                $fleet[$sev] += (int) data_get($t->latest, "severity_counts.$sev", 0);
            }
        }

        $topFindings = Finding::query()
            ->whereIn('severity', ['critical', 'high'])
            ->whereIn('scan_id', $targets->pluck('latest.id')->filter())
            ->with('target')
            ->orderBySeverity()
            ->limit(15)
            ->get();

        return view('dashboard.index', compact('targets', 'fleet', 'topFindings'));
    }
}
