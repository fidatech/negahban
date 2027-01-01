@extends('layouts.app')
@section('title', $target->name.' · history')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <a href="{{ route('targets.index') }}" class="text-xs text-slate-500 hover:text-slate-300">← Targets</a>
        <h1 class="text-2xl font-semibold tracking-tight mt-1">{{ $target->name }}</h1>
        <p class="text-slate-500 text-sm">{{ $target->host() }}</p>
    </div>
    @auth
        @if (auth()->user()->canOperate())
            <form method="POST" action="{{ route('targets.scan', $target) }}">
                @csrf
                <button class="rounded-lg bg-brandorange text-ink font-semibold px-4 py-2 text-sm hover:brightness-110">Scan now</button>
            </form>
        @endif
    @endauth
</div>

{{-- Score trend sparkline --}}
@if ($trend->count() > 1)
    @php
        $w = 640; $h = 120; $pad = 8;
        $n = $trend->count();
        $pts = $trend->values()->map(function ($s, $i) use ($n, $w, $h, $pad) {
            $x = $pad + ($i / max(1, $n - 1)) * ($w - 2 * $pad);
            $y = $h - $pad - (($s->score ?? 0) / 100) * ($h - 2 * $pad);
            return round($x, 1).','.round($y, 1);
        })->implode(' ');
    @endphp
    <div class="rounded-2xl border border-edge bg-panel/60 p-5 mb-6">
        <div class="text-sm text-slate-400 mb-3">Score trend (last {{ $n }} scans)</div>
        <svg viewBox="0 0 {{ $w }} {{ $h }}" class="w-full h-28" preserveAspectRatio="none">
            <line x1="{{ $pad }}" y1="{{ $h-$pad }}" x2="{{ $w-$pad }}" y2="{{ $h-$pad }}" stroke="#1f2a3a" stroke-width="1"/>
            <polyline points="{{ $pts }}" fill="none" stroke="#ff7a1a" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
        </svg>
    </div>
@endif

<div class="rounded-2xl border border-edge bg-panel/60 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="text-slate-500 text-xs uppercase tracking-wide border-b border-edge/60">
            <tr>
                <th class="text-start font-medium px-4 py-3">When</th>
                <th class="text-start font-medium px-4 py-3">Grade</th>
                <th class="text-start font-medium px-4 py-3">Score</th>
                <th class="text-start font-medium px-4 py-3 hidden sm:table-cell">Findings</th>
                <th class="text-start font-medium px-4 py-3 hidden md:table-cell">Mode</th>
                <th class="text-end font-medium px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-edge/60">
            @forelse ($scans as $scan)
                <tr class="hover:bg-ink/30">
                    <td class="px-4 py-3 text-slate-300">{{ $scan->created_at->format('Y-m-d H:i') }}</td>
                    <td class="px-4 py-3"><span class="inline-grid place-items-center h-8 w-8 rounded-lg ring-1 font-bold {{ $gradeColor($scan->grade) }}">{{ $scan->grade }}</span></td>
                    <td class="px-4 py-3 text-slate-300">{{ $scan->score }}/100</td>
                    <td class="px-4 py-3 hidden sm:table-cell">
                        <span class="flex flex-wrap gap-1">
                            @foreach (['critical','high','medium','low'] as $sev)
                                @if ($scan->severityCount($sev))
                                    <span class="text-xs px-1.5 py-0.5 rounded ring-1 {{ $sevColor($sev) }}">{{ $scan->severityCount($sev) }}</span>
                                @endif
                            @endforeach
                        </span>
                    </td>
                    <td class="px-4 py-3 hidden md:table-cell text-xs text-slate-500">{{ $scan->intrusive ? 'active' : 'passive' }}</td>
                    <td class="px-4 py-3 text-end"><a href="{{ route('scans.show', $scan) }}" class="text-brandorange hover:brightness-110">View report</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No completed scans yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $scans->links() }}</div>
@endsection
