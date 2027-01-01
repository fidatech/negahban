@extends('layouts.app')
@section('title', 'Users')

@section('content')
<div class="mb-6">
    <div class="mono text-[11px] text-slate-500 mb-1">root@negahban:~# ./users --all</div>
    <h1 class="text-2xl font-semibold tracking-tight text-white">Users</h1>
    <p class="text-slate-500 text-sm mt-1 mono">accounts that can sign in and scan their own sites</p>
</div>

<div class="rounded-2xl border border-edge bg-panel/70 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="mono text-slate-500 text-[11px] uppercase tracking-widest border-b border-edge/70 bg-ink/40">
            <tr>
                <th class="text-start font-medium px-4 py-3">User</th>
                <th class="text-start font-medium px-4 py-3">Role</th>
                <th class="text-start font-medium px-4 py-3 hidden sm:table-cell">Sites</th>
                <th class="text-start font-medium px-4 py-3 hidden md:table-cell">Joined</th>
                <th class="text-end font-medium px-4 py-3">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-edge/60">
            @foreach ($users as $u)
                @php $self = $u->id === auth()->id(); @endphp
                <tr class="hover:bg-ink/40">
                    <td class="px-4 py-3.5">
                        <div class="font-medium text-slate-100">{{ $u->name }} @if ($self)<span class="mono text-[10px] text-slate-500">(you)</span>@endif</div>
                        <div class="mono text-xs text-cyanx/80">{{ $u->email }}</div>
                    </td>
                    <td class="px-4 py-3.5">
                        <span class="mono text-[11px] px-2 py-0.5 rounded ring-1 {{ $u->role === 'admin' ? 'text-brandorange ring-brandorange/40 bg-brandorange/10' : 'text-slate-300 ring-edge2 bg-ink/40' }}">{{ $u->role }}</span>
                    </td>
                    <td class="px-4 py-3.5 hidden sm:table-cell mono text-slate-300">{{ $u->targets_count }}</td>
                    <td class="px-4 py-3.5 hidden md:table-cell mono text-xs text-slate-500">{{ $u->created_at?->format('Y-m-d') }}</td>
                    <td class="px-4 py-3.5">
                        <div class="flex items-center justify-end gap-2">
                            @unless ($self)
                                <form method="POST" action="{{ route('admin.users.role', $u) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="role" value="{{ $u->role === 'admin' ? 'operator' : 'admin' }}">
                                    <button class="btn btn-sm btn-ghost">{{ $u->role === 'admin' ? '↓ make operator' : '↑ make admin' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}"
                                      onsubmit="return confirm('Remove {{ $u->name }}? They lose access and their sites drop out of view.')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-danger">remove</button>
                                </form>
                            @else
                                <span class="mono text-[11px] text-slate-600">—</span>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $users->links() }}</div>
@endsection
