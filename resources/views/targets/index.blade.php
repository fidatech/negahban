@extends('layouts.app')
@section('title', 'Targets')

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-semibold tracking-tight">Targets</h1>
    @auth
        @if (auth()->user()->canOperate())
            <a href="{{ route('targets.create') }}" class="rounded-lg bg-brandorange text-ink font-semibold px-4 py-2 text-sm hover:brightness-110">+ Add target</a>
        @endif
    @endauth
</div>

<div class="rounded-2xl border border-edge bg-panel/60 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="text-slate-500 text-xs uppercase tracking-wide border-b border-edge/60">
            <tr>
                <th class="text-start font-medium px-4 py-3">Target</th>
                <th class="text-start font-medium px-4 py-3 hidden sm:table-cell">Env</th>
                <th class="text-start font-medium px-4 py-3 hidden md:table-cell">Authorized</th>
                <th class="text-start font-medium px-4 py-3">Findings</th>
                <th class="text-end font-medium px-4 py-3">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-edge/60">
            @forelse ($targets as $t)
                <tr class="hover:bg-ink/30">
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-100">{{ $t->name }}</div>
                        <div class="text-xs text-slate-500">{{ $t->host() }}</div>
                    </td>
                    <td class="px-4 py-3 hidden sm:table-cell">
                        <span class="text-xs px-2 py-0.5 rounded ring-1 {{ $t->environment === 'staging' ? 'text-sky-300 ring-sky-500/40 bg-sky-500/10' : 'text-slate-300 ring-edge bg-ink/40' }}">{{ $t->environment }}</span>
                    </td>
                    <td class="px-4 py-3 hidden md:table-cell">
                        @if ($t->authorized_at)
                            <span class="text-xs text-emerald-400">✓ active scans ok</span>
                        @else
                            <span class="text-xs text-slate-500">passive only</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-slate-300">{{ $t->findings_count }}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-3">
                            <a href="{{ route('scans.index', $t) }}" class="text-slate-300 hover:text-white">History</a>
                            @auth
                                @if (auth()->user()->canOperate())
                                    <form method="POST" action="{{ route('targets.scan', $t) }}">
                                        @csrf
                                        <button class="text-brandorange font-medium hover:brightness-110">Scan</button>
                                    </form>
                                    <a href="{{ route('targets.edit', $t) }}" class="text-slate-400 hover:text-white">Edit</a>
                                    <form method="POST" action="{{ route('targets.destroy', $t) }}"
                                          onsubmit="return confirm('Delete {{ $t->name }} and all its scans?')">
                                        @csrf @method('DELETE')
                                        <button class="text-rose-400/80 hover:text-rose-300">Delete</button>
                                    </form>
                                @endif
                            @endauth
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No targets yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $targets->links() }}</div>
@endsection
