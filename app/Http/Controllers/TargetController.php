<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTargetRequest;
use App\Jobs\RunScanJob;
use App\Models\Target;
use Illuminate\Http\Request;

class TargetController extends Controller
{
    public function index(Request $request)
    {
        $targets = Target::withCount('findings')
            ->where('user_id', $request->user()->id)
            ->orderBy('name')
            ->paginate(20); // rule 18

        return view('targets.index', compact('targets'));
    }

    public function create()
    {
        $this->authorizeOperator();

        return view('targets.create', [
            'target'  => new Target(['environment' => 'production', 'repo_ref' => 'main']),
            'modules' => config('negahban.modules'),
        ]);
    }

    public function store(StoreTargetRequest $request)
    {
        $target = new Target;

        return $this->save($target, $request);
    }

    public function edit(Target $target)
    {
        $this->authorizeOperator();
        $this->authorizeOwner($target);

        return view('targets.create', [
            'target'  => $target,
            'modules' => config('negahban.modules'),
        ]);
    }

    public function update(StoreTargetRequest $request, Target $target)
    {
        $this->authorizeOwner($target);

        return $this->save($target, $request);
    }

    public function destroy(Target $target)
    {
        $this->authorizeOperator();
        $this->authorizeOwner($target);
        $target->delete();

        return redirect()->route('targets.index')->with('status', 'Target deleted.');
    }

    /** Launch a scan for a single target. */
    public function scan(Request $request, Target $target)
    {
        $this->authorizeOperator();
        $this->authorizeOwner($target);
        RunScanJob::dispatch($target->id);

        return back()->with('status', "Scan queued for {$target->name}.");
    }

    private function save(Target $target, StoreTargetRequest $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validated();

        // Domain-only form: derive a name from the host and default the rest.
        if (empty($data['name'])) {
            $data['name'] = parse_url($data['url'] ?? '', PHP_URL_HOST) ?: ($data['url'] ?? 'target');
        }
        $data['environment'] = $data['environment'] ?? 'production';
        $data['scan_frequency'] = $data['scan_frequency'] ?? 'off';
        $data['scan_depth'] = $data['scan_depth'] ?? 'standard';

        // Module toggles: an unchecked-all submission means "run everything",
        // so treat an empty/missing selection as null (= all modules).
        if (empty($data['enabled_modules'])) {
            $data['enabled_modules'] = null;
        }

        // Translate the authorization attestation into a timestamp + who.
        $authorized = (bool) ($data['authorized'] ?? false);
        unset($data['authorized']);

        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        if ($authorized && is_null($target->authorized_at)) {
            $data['authorized_at'] = now();
            $data['authorized_by'] = $request->user()->email;
        } elseif (! $authorized) {
            $data['authorized_at'] = null;
            $data['authorized_by'] = null;
        }

        // Every target belongs to whoever created it — this is what keeps one
        // account's sites and findings invisible to another account.
        if (! $target->exists) {
            $data['user_id'] = $request->user()->id;
        }

        $target->fill($data)->save();

        return redirect()
            ->route('targets.index')
            ->with('status', "Target “{$target->name}” saved.");
    }

    private function authorizeOperator(): void
    {
        abort_unless(request()->user()?->canOperate(), 403);
    }

    /** A user may only touch the targets they own. */
    private function authorizeOwner(Target $target): void
    {
        abort_unless($target->user_id === request()->user()?->id, 403);
    }
}
