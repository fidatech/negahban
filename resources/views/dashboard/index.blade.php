@extends('layouts.app')
@section('title', 'Fleet')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">Fleet overview</h1>
        <p class="text-slate-500 text-sm mt-1">Latest security &amp; quality posture across your sites.</p>
    </div>
    <a href="{{ route('targets.create') }}" class="rounded-lg bg-brandorange text-ink font-semibold px-4 py-2 text-sm hover:brightness-110">+ Add target</a>
</div>

{{-- Fleet-wide severity roll-up --}}
<div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-8">
    @foreach (['critical','high','medium','low','info'] as $sev)
        <div class="rounded-xl border border-edge bg-panel/60 p-4">
            <div class="text-3xl font-semibold {{ explode(' ', $sevColor($sev))[0] }}">{{ $fleet[$sev] }}</div>
            <div class="text-xs uppercase tracking-wide text-slate-500 mt-1">{{ $sev }}</div>
        </div>
    @endforeach
</div>

@if ($targets->isEmpty())
    <div class="rounded-2xl border border-dashed border-edge bg-panel/40 p-12 text-center">
        <div class="text-5xl mb-3">🛡️</div>
        <h3 class="text-lg font-medium text-slate-200">No targets yet</h3>
        <p class="text-slate-500 text-sm mt-1 mb-5">Add your first site or system and run a scan to see its grade.</p>
        <a href="{{ route('targets.create') }}" class="inline-block rounded-lg bg-brandorange text-ink font-semibold px-4 py-2 text-sm">Add your first target</a>
    </div>
@else
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-10">
        @foreach ($targets as $t)
            @php $scan = $t->latest; @endphp
            <div class="rounded-2xl border border-edge bg-panel/60 p-5 hover:border-brandorange/40 transition">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium text-slate-100 truncate">{{ $t->name }}</div>
                        <div class="text-xs text-slate-500 truncate">{{ $t->host() }}</div>
                    </div>
                    @if ($scan)
                        <span class="shrink-0 inline-grid place-items-center h-11 w-11 rounded-xl ring-1 font-bold text-xl {{ $gradeColor($scan->grade) }}">{{ $scan->grade }}</span>
                    @else
                        <span class="shrink-0 inline-grid place-items-center h-11 w-11 rounded-xl ring-1 ring-edge text-slate-600 text-xs">—</span>
                    @endif
                </div>

                @if ($scan)
                    <div class="flex flex-wrap gap-1.5 mt-4">
                        @foreach (['critical','high','medium','low'] as $sev)
                            @if ($scan->severityCount($sev) > 0)
                                <span class="text-xs px-2 py-0.5 rounded-md ring-1 {{ $sevColor($sev) }}">{{ $scan->severityCount($sev) }} {{ $sev }}</span>
                            @endif
                        @endforeach
                        @if (collect(['critical','high','medium','low'])->every(fn($s) => $scan->severityCount($s) === 0))
                            <span class="text-xs px-2 py-0.5 rounded-md ring-1 text-emerald-300 bg-emerald-500/10 ring-emerald-500/40">clean</span>
                        @endif
                    </div>
                    <div class="text-xs text-slate-500 mt-3">Scanned {{ $scan->created_at->diffForHumans() }} · score {{ $scan->score }}/100</div>
                @else
                    <div class="text-xs text-slate-500 mt-4">Not scanned yet.</div>
                @endif

                <div class="flex items-center gap-2 mt-4 pt-4 border-t border-edge/60">
                    <a href="{{ route('scans.index', $t) }}" class="text-sm text-slate-300 hover:text-white">History</a>
                    @if ($scan)
                        <span class="text-slate-700">·</span>
                        <a href="{{ route('scans.show', $scan) }}" class="text-sm text-slate-300 hover:text-white">Latest report</a>
                    @endif
                    @auth
                        @if (auth()->user()->canOperate())
                            <form method="POST" action="{{ route('targets.scan', $t) }}" class="ms-auto">
                                @csrf
                                <button class="text-sm font-medium text-brandorange hover:brightness-110">Scan now</button>
                            </form>
                        @endif
                    @endauth
                </div>

                @unless ($t->authorized_at)
                    <div class="mt-3 text-[11px] text-amber-400/80">Active scans disabled — not marked authorized</div>
                @endunless
            </div>
        @endforeach
    </div>

    {{-- Top open critical/high findings across the fleet --}}
    @if ($topFindings->isNotEmpty())
        <h2 class="text-lg font-semibold mb-3">Most urgent open findings</h2>
        <div class="rounded-2xl border border-edge bg-panel/60 divide-y divide-edge/60">
            @foreach ($topFindings as $f)
                <a href="{{ route('scans.show', $f->scan_id) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-ink/40">
                    <span class="text-xs px-2 py-0.5 rounded-md ring-1 shrink-0 {{ $sevColor($f->severity) }}">{{ $f->severity }}</span>
                    <span class="min-w-0 flex-1 truncate text-sm text-slate-200">{{ $f->title }}</span>
                    <span class="text-xs text-slate-500 truncate max-w-[30%]">{{ $f->target->host() }}</span>
                </a>
            @endforeach
        </div>
    @endif
@endif
@endsection
