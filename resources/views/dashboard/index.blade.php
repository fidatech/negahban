@extends('layouts.app')
@section('title', 'Fleet')

@section('content')
{{-- command-prompt header --}}
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
    <div>
        <div class="mono text-[11px] text-slate-500 mb-1">root@negahban:~# ./scan --fleet</div>
        <h1 class="text-2xl font-semibold tracking-tight text-white">Fleet overview</h1>
        <p class="text-slate-500 text-sm mt-1 mono">security &amp; quality posture across your sites</p>
    </div>
    <a href="{{ route('targets.create') }}" class="btn btn-primary">+ add target</a>
</div>

{{-- Fleet-wide severity roll-up --}}
<div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-8">
    @foreach (['critical','high','medium','low','info'] as $sev)
        <div class="rounded-xl border border-edge bg-panel/60 p-4 relative overflow-hidden">
            <div class="mono text-3xl font-semibold {{ explode(' ', $sevColor($sev))[0] }}">{{ str_pad((string) $fleet[$sev], 2, '0', STR_PAD_LEFT) }}</div>
            <div class="mono text-[10px] uppercase tracking-[.2em] text-slate-500 mt-1">{{ $sev }}</div>
        </div>
    @endforeach
</div>

@if ($targets->isEmpty())
    <div class="rounded-2xl border border-dashed border-edge bg-panel/40 p-12 text-center">
        <div class="mono text-term text-sm mb-3">[ no targets loaded ]</div>
        <h3 class="text-lg font-medium text-slate-200">Add your first target</h3>
        <p class="text-slate-500 text-sm mt-1 mb-5 mono">register a site, then run a scan to get its grade</p>
        <a href="{{ route('targets.create') }}" class="btn btn-primary">+ add target</a>
    </div>
@else
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-10">
        @foreach ($targets as $t)
            @php $scan = $t->latest; @endphp
            <div class="rounded-2xl border border-edge bg-panel/60 p-5 hover:border-brandorange/40 transition">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium text-slate-100 truncate">{{ $t->name }}</div>
                        <div class="mono text-xs text-cyanx/80 truncate">{{ $t->host() }}</div>
                    </div>
                    @if ($scan)
                        <span class="shrink-0 inline-grid place-items-center h-11 w-11 rounded-xl ring-1 font-bold text-xl mono {{ $gradeColor($scan->grade) }}">{{ $scan->grade }}</span>
                    @else
                        <span class="shrink-0 inline-grid place-items-center h-11 w-11 rounded-xl ring-1 ring-edge text-slate-600 text-xs mono">—</span>
                    @endif
                </div>

                @if ($scan)
                    <div class="flex flex-wrap gap-1.5 mt-4">
                        @foreach (['critical','high','medium','low'] as $sev)
                            @if ($scan->severityCount($sev) > 0)
                                <span class="mono text-xs px-2 py-0.5 rounded-md ring-1 {{ $sevColor($sev) }}">{{ $scan->severityCount($sev) }} {{ $sev }}</span>
                            @endif
                        @endforeach
                        @if (collect(['critical','high','medium','low'])->every(fn($s) => $scan->severityCount($s) === 0))
                            <span class="mono text-xs px-2 py-0.5 rounded-md ring-1 text-emerald-300 bg-emerald-500/10 ring-emerald-500/40">clean</span>
                        @endif
                    </div>
                    <div class="mono text-xs text-slate-500 mt-3">last scan {{ $scan->created_at->diffForHumans() }} · score {{ $scan->score }}/100</div>
                @else
                    <div class="mono text-xs text-slate-500 mt-4">not scanned yet</div>
                @endif

                <div class="flex items-center gap-2 mt-4 pt-4 border-t border-edge/60">
                    @auth
                        @if (auth()->user()->canOperate())
                            <form method="POST" action="{{ route('targets.scan', $t) }}">
                                @csrf
                                <button class="btn btn-sm btn-primary">▸ scan</button>
                            </form>
                        @endif
                    @endauth
                    <a href="{{ route('scans.index', $t) }}" class="btn btn-sm btn-ghost">history</a>
                    @if ($scan)
                        <a href="{{ route('scans.show', $scan) }}" class="btn btn-sm btn-ghost ms-auto">report ↗</a>
                    @endif
                </div>

                @unless ($t->authorized_at)
                    <div class="mono mt-3 text-[11px] text-amber-400/80">○ passive only — not marked authorized</div>
                @endunless
            </div>
        @endforeach
    </div>

    {{-- Top open critical/high findings across the fleet --}}
    @if ($topFindings->isNotEmpty())
        <div class="mono text-[11px] text-slate-500 mb-2">root@negahban:~# ./triage --critical --high</div>
        <h2 class="text-lg font-semibold mb-3 text-white">Most urgent open findings</h2>
        <div class="rounded-2xl border border-edge bg-panel/60 divide-y divide-edge/60 overflow-hidden">
            @foreach ($topFindings as $f)
                <a href="{{ route('scans.show', $f->scan_id) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-ink/40">
                    <span class="mono text-xs px-2 py-0.5 rounded-md ring-1 shrink-0 {{ $sevColor($f->severity) }}">{{ $f->severity }}</span>
                    <span class="min-w-0 flex-1 truncate text-sm text-slate-200">{{ $f->title }}</span>
                    <span class="mono text-xs text-slate-500 truncate max-w-[30%]">{{ $f->target->host() }}</span>
                </a>
            @endforeach
        </div>
    @endif
@endif
@endsection
