@extends('layouts.app')
@section('title', $target->exists ? 'Edit target' : 'Add target')

@section('content')
@php $enabled = $target->enabled_modules ?? []; @endphp
<div class="max-w-2xl mx-auto">
    <h1 class="text-2xl font-semibold tracking-tight mb-6">{{ $target->exists ? 'Edit target' : 'Add target' }}</h1>

    <form method="POST" action="{{ $target->exists ? route('targets.update', $target) : route('targets.store') }}"
          class="space-y-6">
        @csrf
        @if ($target->exists) @method('PUT') @endif

        <div class="rounded-2xl border border-edge bg-panel/60 p-6 space-y-4">
            <div>
                <label class="block text-sm text-slate-400 mb-1">Name</label>
                <input name="name" value="{{ old('name', $target->name) }}" required
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 focus:border-brandorange focus:ring-0">
                @error('name')<p class="text-sm text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm text-slate-400 mb-1">URL</label>
                <input name="url" type="url" placeholder="https://app.example.com" value="{{ old('url', $target->url) }}" required
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 focus:border-brandorange focus:ring-0">
                @error('url')<p class="text-sm text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm text-slate-400 mb-1">Environment</label>
                    <select name="environment" class="w-full rounded-lg bg-ink border border-edge px-3 py-2 focus:border-brandorange focus:ring-0">
                        @foreach (['production','staging'] as $env)
                            <option value="{{ $env }}" @selected(old('environment', $target->environment) === $env)>{{ ucfirst($env) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm text-slate-400 mb-1">Git branch / ref</label>
                    <input name="repo_ref" value="{{ old('repo_ref', $target->repo_ref ?: 'main') }}"
                        class="w-full rounded-lg bg-ink border border-edge px-3 py-2 focus:border-brandorange focus:ring-0">
                </div>
            </div>
            <div>
                <label class="block text-sm text-slate-400 mb-1">Repository URL <span class="text-slate-600">(optional — enables code &amp; secret scanning)</span></label>
                <input name="repo_url" value="{{ old('repo_url', $target->repo_url) }}" placeholder="git@github.com:fidatech/your-repo.git"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 focus:border-brandorange focus:ring-0">
            </div>
        </div>

        {{-- Module selection --}}
        <div class="rounded-2xl border border-edge bg-panel/60 p-6">
            <h2 class="font-medium mb-1">Modules</h2>
            <p class="text-xs text-slate-500 mb-4">Leave all unchecked to run every passive module. <span class="text-amber-400">Active</span> modules only run on authorized targets.</p>
            <div class="grid sm:grid-cols-2 gap-2.5">
                @foreach ($modules as $slug => $m)
                    <label class="flex items-start gap-2.5 rounded-lg border border-edge/70 bg-ink/40 px-3 py-2.5 cursor-pointer hover:border-brandorange/40">
                        <input type="checkbox" name="enabled_modules[]" value="{{ $slug }}"
                            @checked(in_array($slug, old('enabled_modules', $enabled), true))
                            class="mt-0.5 rounded bg-ink border-edge text-brandorange focus:ring-0">
                        <span class="min-w-0">
                            <span class="text-sm text-slate-200">{{ $m['label'] }}</span>
                            @if ($m['intrusive'])
                                <span class="ms-1 text-[10px] uppercase tracking-wide text-amber-400 ring-1 ring-amber-500/40 rounded px-1 py-0.5">active</span>
                            @endif
                            <span class="block text-[11px] text-slate-600">{{ $slug }} · {{ $m['group'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- Authorization gate --}}
        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-6">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="authorized" value="1" @checked(old('authorized', (bool) $target->authorized_at))
                    class="mt-1 rounded bg-ink border-amber-500/50 text-brandorange focus:ring-0">
                <span class="text-sm text-amber-100/90">
                    <span class="font-medium">I own or am authorized to security-test this target.</span>
                    <span class="block text-amber-200/60 text-xs mt-1">
                        Required before any active/aggressive module (nuclei, ZAP) will run. On production targets you must also enable an active module above. Staging is scanned actively once authorized.
                    </span>
                </span>
            </label>
            @if ($target->exists && $target->authorized_at)
                <p class="text-xs text-slate-500 mt-3">Authorized {{ $target->authorized_at->diffForHumans() }} by {{ $target->authorized_by }}.</p>
            @endif
        </div>

        <div class="flex items-center gap-3">
            <button class="rounded-lg bg-brandorange text-ink font-semibold px-5 py-2.5 hover:brightness-110">Save target</button>
            <a href="{{ route('targets.index') }}" class="text-slate-400 hover:text-white text-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
