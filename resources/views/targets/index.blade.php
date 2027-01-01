@extends('layouts.app')
@section('title', 'Targets')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">Targets</h1>
        <p class="font-mono text-xs text-slate-500 mt-1">{{ $targets->total() }} host(s) under watch</p>
    </div>
    @auth
        @if (auth()->user()->canOperate())
            <a href="{{ route('targets.create') }}" class="btn btn-primary">+ add target</a>
        @endif
    @endauth
</div>

<div class="rounded-2xl border border-edge bg-panel/70 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="font-mono text-slate-500 text-[11px] uppercase tracking-widest border-b border-edge/70 bg-ink/40">
            <tr>
                <th class="text-start font-medium px-4 py-3">Target</th>
                <th class="text-start font-medium px-4 py-3 hidden sm:table-cell">Env</th>
                <th class="text-start font-medium px-4 py-3 hidden md:table-cell">Scope</th>
                <th class="text-start font-medium px-4 py-3">Findings</th>
                <th class="text-end font-medium px-4 py-3">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-edge/60">
            @forelse ($targets as $t)
                <tr class="hover:bg-ink/40 transition">
                    <td class="px-4 py-3.5">
                        <div class="font-medium text-slate-100">{{ $t->name }}</div>
                        <div class="font-mono text-xs text-cyanx/80">{{ $t->host() }}</div>
                    </td>
                    <td class="px-4 py-3.5 hidden sm:table-cell">
                        <span class="font-mono text-[11px] px-2 py-0.5 rounded ring-1 {{ $t->environment === 'staging' ? 'text-cyanx ring-cyanx/40 bg-cyanx/10' : 'text-slate-300 ring-edge2 bg-ink/40' }}">{{ $t->environment }}</span>
                    </td>
                    <td class="px-4 py-3.5 hidden md:table-cell">
                        @if ($t->authorized_at)
                            <span class="font-mono text-[11px] text-term">● active authorized</span>
                        @else
                            <span class="font-mono text-[11px] text-slate-500">○ passive only</span>
                        @endif
                    </td>
                    <td class="px-4 py-3.5">
                        <span class="font-mono text-slate-300">{{ $t->findings_count }}</span>
                    </td>
                    <td class="px-4 py-3.5">
                        <div class="flex items-center justify-end gap-2">
                            @auth
                                @if (auth()->user()->canOperate())
                                    <form method="POST" action="{{ route('targets.scan', $t) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-primary">▸ scan</button>
                                    </form>
                                @endif
                            @endauth
                            <a href="{{ route('scans.index', $t) }}" class="btn btn-sm btn-ghost">history</a>
                            @auth
                                @if (auth()->user()->canOperate())
                                    <a href="{{ route('targets.edit', $t) }}" class="btn btn-sm btn-ghost">edit</a>
                                    <form method="POST" action="{{ route('targets.destroy', $t) }}"
                                          onsubmit="return confirm('Delete {{ $t->name }} and all its scans?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-danger">delete</button>
                                    </form>
                                @endif
                            @endauth
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-12 text-center">
                    <div class="font-mono text-slate-500 text-sm">no targets yet</div>
                    @auth @if (auth()->user()->canOperate())
                        <a href="{{ route('targets.create') }}" class="btn btn-primary mt-4">+ add your first target</a>
                    @endif @endauth
                </td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $targets->links() }}</div>
@endsection
