<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use Illuminate\Http\Request;

class FindingController extends Controller
{
    /** Triage a single finding: open / resolved / ignored / false_positive. */
    public function updateStatus(Request $request, Finding $finding)
    {
        $finding->loadMissing('target');
        abort_unless($finding->target?->user_id === $request->user()?->id, 403);

        $data = $request->validate([
            'status'      => ['required', 'in:'.implode(',', Finding::STATUSES)],
            'status_note' => ['nullable', 'string', 'max:255'],
        ]);

        $finding->update($data);

        return back()->with('status', 'Finding marked “'.$finding->statusLabel().'”.');
    }
}
