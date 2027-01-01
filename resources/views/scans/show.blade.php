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
<div class="grid grid-cols-5 gap-2 mb-6">
    @foreach (['critical','high','medium','low','info'] as $sev)
        <div class="rounded-xl border border-edge bg-panel/60 p-3 text-center">
            <div class="text-2xl font-semibold {{ explode(' ', $sevColor($sev))[0] }}">{{ $scan->severityCount($sev) }}</div>
            <div class="text-[11px] uppercase tracking-wide text-slate-500">{{ $sev }}</div>
        </div>
    @endforeach
</div>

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
                <span class="text-xs px-2 py-1 rounded-lg ring-1 {{ $c }}" title="{{ $run['error'] ?? '' }}">
                    {{ $label }}
                    @if ($st === 'ok' && isset($run['findings'])) · {{ $run['findings'] }} @endif
                    @if ($st !== 'ok') · {{ $st }} @endif
                </span>
            @endforeach
        </div>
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
                    @php $isNew = $priorPrints->isNotEmpty() && ! $priorPrints->has($f->fingerprint); @endphp
                    <details class="group rounded-xl border border-edge bg-panel/60 overflow-hidden">
                        <summary class="flex items-center gap-3 px-4 py-3 cursor-pointer list-none hover:bg-ink/30">
                            <span class="text-xs px-2 py-0.5 rounded-md ring-1 shrink-0 {{ $sevColor($sev) }}">{{ $sev }}</span>
                            <span class="flex-1 min-w-0 text-sm text-slate-100 truncate">{{ $f->title }}</span>
                            @if ($isNew)<span class="text-[10px] uppercase tracking-wide text-brandorange ring-1 ring-brandorange/40 rounded px-1.5 py-0.5 shrink-0">new</span>@endif
                            <span class="text-xs text-slate-600 shrink-0 hidden sm:inline">{{ data_get(config("negahban.modules.{$f->module}"), 'label', $f->module) }}</span>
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
        <div class="text-4xl mb-2">✅</div>
        <p class="text-emerald-200">No findings in this scan. Clean run.</p>
    </div>
@endif
@endsection
