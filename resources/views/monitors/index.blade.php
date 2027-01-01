@extends('layouts.app')
@section('title', 'Monitors')

@section('content')
<div class="mb-6">
    <div class="mono text-[11px] text-slate-500 mb-1">root@negahban:~# ./monitor --fleet</div>
    <h1 class="text-2xl font-semibold tracking-tight text-white">Monitors</h1>
    <p class="text-slate-500 text-sm mt-1 mono">live TLS-certificate expiry &amp; uptime across your sites</p>
</div>

@if ($targets->isEmpty())
    <div class="rounded-2xl border border-dashed border-edge bg-panel/40 p-12 text-center">
        <div class="mono text-term text-sm mb-3">[ no targets to monitor ]</div>
        <a href="{{ route('targets.create') }}" class="btn btn-primary">+ add target</a>
    </div>
@else
    <div class="rounded-2xl border border-edge bg-panel/70 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="mono text-slate-500 text-[11px] uppercase tracking-widest border-b border-edge/70 bg-ink/40">
                <tr>
                    <th class="text-start font-medium px-4 py-3">Site</th>
                    <th class="text-start font-medium px-4 py-3">Status</th>
                    <th class="text-start font-medium px-4 py-3 hidden sm:table-cell">Latency</th>
                    <th class="text-start font-medium px-4 py-3">TLS cert</th>
                    <th class="text-start font-medium px-4 py-3 hidden md:table-cell">Issuer</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-edge/60">
                @foreach ($targets as $t)
                    @php
                        $m = $t->monitor; $http = $m['http']; $cert = $m['cert'];
                        $days = $cert['days'];
                        $certColor = is_null($days) ? 'text-slate-500'
                            : ($days < 14 ? 'text-rose-300' : ($days < 30 ? 'text-amber-300' : 'text-emerald-300'));
                    @endphp
                    <tr class="hover:bg-ink/40">
                        <td class="px-4 py-3.5">
                            <div class="font-medium text-slate-100">{{ $t->name }}</div>
                            <div class="mono text-xs text-cyanx/80">{{ $t->host() }}</div>
                        </td>
                        <td class="px-4 py-3.5">
                            @if ($http['ok'])
                                <span class="mono text-xs text-emerald-300">● up {{ $http['code'] }}</span>
                            @else
                                <span class="mono text-xs text-rose-300">✕ down{{ $http['code'] ? ' '.$http['code'] : '' }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 hidden sm:table-cell mono text-xs text-slate-400">{{ $http['ms'] !== null ? $http['ms'].' ms' : '—' }}</td>
                        <td class="px-4 py-3.5 mono text-xs {{ $certColor }}">
                            @if (! is_null($days))
                                {{ $days }}d left <span class="text-slate-600">({{ $cert['expiry'] }})</span>
                            @else
                                {{ $cert['note'] ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-3.5 hidden md:table-cell mono text-xs text-slate-500">{{ $cert['issuer'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="mono text-[11px] text-slate-600 mt-3">cached for 5 min · cert turns amber under 30 days, red under 14</p>
@endif
@endsection
