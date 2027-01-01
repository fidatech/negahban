@extends('layouts.app')
@section('title', $scan->target->name.' · report')

@section('content')
<div class="flex items-start justify-between gap-4 mb-6">
    <div>
        <a href="{{ route('scans.index', $scan->target) }}" class="mono text-xs text-slate-500 hover:text-slate-300">← {{ $scan->target->name }} history</a>
        <h1 class="text-2xl font-semibold tracking-tight mt-1 text-white">Scan report</h1>
        <p class="mono text-slate-500 text-sm">{{ $scan->target->host() }} · {{ $scan->created_at->format('Y-m-d H:i') }}
            @if ($scan->durationSeconds() !== null) · {{ $scan->durationSeconds() }}s @endif
            · {{ $scan->intrusive ? '● active scan' : '○ passive scan' }}
        </p>
        @auth
            @if (auth()->user()->canOperate())
                <form method="POST" action="{{ route('targets.scan', $scan->target) }}" class="mt-3">
                    @csrf
                    <button class="btn btn-sm btn-primary">▸ re-scan</button>
                </form>
            @endif
        @endauth
    </div>
    <div class="text-center shrink-0">
        <span class="inline-grid place-items-center h-16 w-16 rounded-2xl ring-1 font-bold text-3xl mono {{ $gradeColor($scan->grade) }}">{{ $scan->grade }}</span>
        <div class="mono text-xs text-slate-500 mt-1">{{ $scan->score }}/100</div>
    </div>
</div>

{{-- Severity summary --}}
<div class="grid grid-cols-5 gap-2 mb-4">
    @foreach (['critical','high','medium','low','info'] as $sev)
        <div class="rounded-xl border border-edge bg-panel/60 p-3 text-center">
            <div class="mono text-2xl font-semibold {{ explode(' ', $sevColor($sev))[0] }}">{{ $scan->severityCount($sev) }}</div>
            <div class="mono text-[11px] uppercase tracking-wide text-slate-500">{{ $sev }}</div>
        </div>
    @endforeach
</div>

{{-- AI fix-prompt toolbar: paste the whole report into Claude/ChatGPT --}}
@php $flat = $findings->flatten(); @endphp
@if ($flat->isNotEmpty())
    <div class="rounded-2xl border border-cyanx/25 bg-cyanx/[.04] p-4 mb-8 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-[12rem]">
            <div class="mono text-sm text-cyanx">AI fix prompt</div>
            <div class="mono text-[11px] text-slate-500">copy a ready-made prompt and paste it into Claude or ChatGPT to get the fixes</div>
        </div>
        <button type="button" class="btn btn-sm btn-term" data-copy="np-all" data-label="⧉ copy all {{ $flat->count() }} fixes">⧉ copy all {{ $flat->count() }} fixes</button>
        <textarea id="np-all" class="hidden">{{ $scan->aggregateFixPrompt($flat) }}</textarea>
    </div>
@endif

{{-- Module run log --}}
@if ($scan->module_runs)
    <div class="rounded-2xl border border-edge bg-panel/60 p-4 mb-8">
        <div class="text-xs uppercase tracking-wide text-slate-500 mb-3">Modules run</div>
        <div class="flex flex-wrap gap-2">
            @foreach ($scan->module_runs as $slug => $run)
                @php
                    $label = data_get(config("negahban.modules.$slug"), 'label', $slug);
                    $st = $run['status'] ?? 'ok';
                    $c = ['ok' => 'ring-emerald-500/40 text-emerald-300','skipped' => 'ring-edge text-slate-500','error' => 'ring-rose-500/40 text-rose-300'][$st] ?? 'ring-edge text-slate-400';
                @endphp
                <span class="mono text-xs px-2 py-1 rounded-lg ring-1 {{ $c }}" title="{{ $run['error'] ?? '' }}">
                    {{ $label }}
                    @if ($st === 'ok' && isset($run['findings'])) · {{ $run['findings'] }} @endif
                    @if ($st !== 'ok') · {{ $st }} @endif
                </span>
            @endforeach
        </div>
        @php $errs = collect($scan->module_runs)->filter(fn ($r) => ($r['status'] ?? '') === 'error' && ! empty($r['error'])); @endphp
        @if ($errs->isNotEmpty())
            <div class="mt-3 pt-3 border-t border-edge/60 space-y-1">
                @foreach ($errs as $slug => $run)
                    <div class="mono text-[11px] text-rose-300/80">
                        <span class="text-slate-500">{{ data_get(config("negahban.modules.$slug"), 'label', $slug) }}:</span>
                        {{ \Illuminate\Support\Str::limit($run['error'], 240) }}
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endif

{{-- Triage filter tabs --}}
@php
    $total = collect($statusCounts)->sum();
    $openN = (int) ($statusCounts['open'] ?? 0);
    $dismN = (int) ($statusCounts['resolved'] ?? 0) + (int) ($statusCounts['ignored'] ?? 0) + (int) ($statusCounts['false_positive'] ?? 0);
    $tabs = [
        ''          => ['all', $total],
        'open'      => ['open', $openN],
        'resolved'  => ['resolved', (int) ($statusCounts['resolved'] ?? 0)],
        'ignored'   => ['ignored', (int) ($statusCounts['ignored'] ?? 0)],
        'false_positive' => ['false positive', (int) ($statusCounts['false_positive'] ?? 0)],
    ];
@endphp
@if ($total > 0)
    <div class="flex flex-wrap items-center gap-1.5 mb-5">
        @foreach ($tabs as $key => [$label, $count])
            @php $active = ($filter ?? '') === $key; @endphp
            <a href="{{ route('scans.show', $scan) }}{{ $key ? '?status='.$key : '' }}"
               class="mono text-xs px-2.5 py-1 rounded-md ring-1 {{ $active ? 'text-white bg-panel2 ring-edge2' : 'text-slate-400 ring-edge hover:text-white hover:ring-edge2' }}">
                {{ $label }} <span class="text-slate-500">{{ $count }}</span>
            </a>
        @endforeach
    </div>
@endif

{{-- Findings grouped by severity --}}
@forelse (['critical','high','medium','low','info'] as $sev)
    @php $group = $findings[$sev] ?? collect(); @endphp
    @if ($group->isNotEmpty())
        <div class="mb-8">
            <h2 class="flex items-center gap-2 text-lg font-semibold mb-3">
                <span class="inline-block h-2.5 w-2.5 rounded-full {{ explode(' ', $sevColor($sev))[1] }}"></span>
                {{ ucfirst($sev) }} <span class="text-slate-500 font-normal text-base">({{ $group->count() }})</span>
            </h2>
            <div class="space-y-3">
                @foreach ($group as $f)
                    @php
                        $isNew = $priorPrints->isNotEmpty() && ! $priorPrints->has($f->fingerprint);
                        $statusChip = [
                            'resolved'       => 'text-emerald-300 ring-emerald-500/40',
                            'ignored'        => 'text-slate-400 ring-edge2',
                            'false_positive' => 'text-sky-300 ring-sky-500/40',
                        ][$f->status] ?? null;
                    @endphp
                    <details class="group rounded-xl border border-edge bg-panel/60 overflow-hidden {{ $f->isDismissed() ? 'opacity-60' : '' }}">
                        <summary class="flex items-center gap-3 px-4 py-3 cursor-pointer list-none hover:bg-ink/30">
                            <span class="mono text-xs px-2 py-0.5 rounded-md ring-1 shrink-0 {{ $sevColor($sev) }}">{{ $sev }}</span>
                            <span class="flex-1 min-w-0 text-sm text-slate-100 truncate {{ $f->isDismissed() ? 'line-through decoration-slate-600' : '' }}">{{ $f->title }}</span>
                            @if ($statusChip)<span class="mono text-[10px] px-1.5 py-0.5 rounded ring-1 shrink-0 {{ $statusChip }}">{{ $f->statusLabel() }}</span>@endif
                            @if ($isNew && ! $f->isDismissed())<span class="mono text-[10px] uppercase tracking-wide text-brandorange ring-1 ring-brandorange/40 rounded px-1.5 py-0.5 shrink-0">new</span>@endif
                            <span class="mono text-xs text-slate-600 shrink-0 hidden sm:inline">{{ data_get(config("negahban.modules.{$f->module}"), 'label', $f->module) }}</span>
                        </summary>
                        <div class="px-4 pb-4 pt-1 space-y-3 text-sm border-t border-edge/60">
                            @if ($f->description)
                                <p class="text-slate-300">{{ $f->description }}</p>
                            @endif
                            @if ($f->location)
                                <div><span class="text-slate-500 text-xs uppercase tracking-wide">Location</span><br>
                                    <code class="text-xs text-sky-300 break-all">{{ $f->location }}</code></div>
                            @endif
                            @if ($f->evidence)
                                <div><span class="text-slate-500 text-xs uppercase tracking-wide">Evidence</span>
                                    <pre class="mt-1 text-xs bg-ink rounded-lg p-3 overflow-x-auto text-slate-300 whitespace-pre-wrap break-all">{{ $f->evidence }}</pre></div>
                            @endif
                            @if ($f->remediation)
                                <div class="rounded-lg bg-emerald-500/5 ring-1 ring-emerald-500/20 p-3">
                                    <span class="text-emerald-400 text-xs uppercase tracking-wide">Fix</span>
                                    <p class="text-slate-200 mt-1">{{ $f->remediation }}</p>
                                </div>
                            @endif
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button type="button" class="btn btn-sm btn-ghost" data-copy="np-{{ $f->id }}" data-label="⧉ copy AI fix prompt">⧉ copy AI fix prompt</button>
                                <textarea id="np-{{ $f->id }}" class="hidden">{{ $f->fixPrompt($scan->target) }}</textarea>

                                <span class="mono text-[11px] text-slate-600 ms-1">triage:</span>
                                @auth
                                    @if (auth()->user()->canOperate())
                                        @foreach (['resolved' => '✓ resolved', 'ignored' => '⊘ ignore', 'false_positive' => '⚑ false +', 'open' => '↺ reopen'] as $st => $lbl)
                                            @if ($f->status !== $st)
                                                <form method="POST" action="{{ route('findings.status', $f) }}">
                                                    @csrf
                                                    <input type="hidden" name="status" value="{{ $st }}">
                                                    <button class="btn btn-sm {{ $st === 'open' ? 'btn-ghost' : ($st === 'resolved' ? 'btn-term' : 'btn-ghost') }}">{{ $lbl }}</button>
                                                </form>
                                            @endif
                                        @endforeach
                                    @endif
                                @endauth
                            </div>
                            @if ($f->reference)
                                <div class="text-xs text-slate-500">Reference:
                                    @if (str_starts_with($f->reference, 'http'))
                                        <a href="{{ $f->reference }}" target="_blank" rel="noopener" class="text-sky-400 hover:underline break-all">{{ $f->reference }}</a>
                                    @else
                                        <span class="text-slate-400">{{ $f->reference }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        </div>
    @endif
@empty
@endforelse

@if ($findings->flatten()->isEmpty())
    <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-10 text-center">
        <div class="mono text-term text-sm mb-2">[ clean run ]</div>
        <p class="text-emerald-200">No findings in this scan.</p>
    </div>
@endif

<script>
(function () {
    function flash(btn, msg) {
        var original = btn.getAttribute('data-label') || btn.textContent;
        btn.textContent = msg;
        setTimeout(function () { btn.textContent = original; }, 1600);
    }
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var src = document.getElementById(btn.getAttribute('data-copy'));
            if (!src) return;
            var text = src.value;
            var done = function () { flash(btn, '✓ copied — paste into your AI'); };
            var fail = function () {
                // Fallback: select the textarea and use execCommand.
                src.classList.remove('hidden');
                src.select();
                try { document.execCommand('copy'); done(); } catch (e) { flash(btn, 'select + copy manually'); }
                src.classList.add('hidden');
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, fail);
            } else {
                fail();
            }
        });
    });
})();
</script>
@endsection
