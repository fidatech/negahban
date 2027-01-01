@extends('layouts.app')
@section('title', $target->exists ? 'Edit target' : 'Add a website')

@section('content')
<div class="max-w-xl mx-auto">
    <div class="mono text-[11px] text-slate-500 mb-1">root@negahban:~# ./target {{ $target->exists ? '--edit' : '--add' }}</div>
    <h1 class="text-2xl font-semibold tracking-tight mb-2 text-white">{{ $target->exists ? 'Edit website' : 'Add a website' }}</h1>
    <p class="text-slate-500 text-sm mb-6 mono">just the domain — Negahban runs a safe, passive scan (no login or code access needed)</p>

    <form method="POST" action="{{ $target->exists ? route('targets.update', $target) : route('targets.store') }}" class="space-y-6">
        @csrf
        @if ($target->exists) @method('PUT') @endif

        <div class="rounded-2xl border border-edge bg-panel/60 p-6">
            <label class="block mono text-xs text-slate-400 mb-1">target url</label>
            <input name="url" type="url" inputmode="url" placeholder="https://example.com"
                value="{{ old('url', $target->url) }}" required autofocus
                class="w-full rounded-lg bg-ink border border-edge px-3 py-2.5 mono text-sm focus:border-brandorange focus:ring-0">
            @error('url')<p class="mono text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
            <p class="mono text-[11px] text-slate-500 mt-2">include <span class="kbd">https://</span> — checks: headers · TLS · DNS/email · CORS · exposed files &amp; secrets · known CVEs · backdoors · outdated JS · CMS · front-end</p>

            <div class="mt-5 pt-5 border-t border-edge/60">
                <label class="block mono text-xs text-slate-400 mb-1">auto-scan schedule</label>
                <select name="scan_frequency"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2.5 mono text-sm focus:border-brandorange focus:ring-0">
                    @foreach (['off' => 'off — scan manually', 'daily' => 'daily', 'weekly' => 'weekly'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(old('scan_frequency', $target->scan_frequency ?? 'off') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
                <p class="mono text-[11px] text-slate-500 mt-1">Negahban re-scans on its own and alerts you on new critical/high findings</p>
            </div>

            <div class="mt-5 pt-5 border-t border-edge/60">
                <label class="block mono text-xs text-slate-400 mb-1">scan depth</label>
                <select name="scan_depth"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2.5 mono text-sm focus:border-brandorange focus:ring-0">
                    @foreach (['quick' => 'quick — fast native checks (~10s)', 'standard' => 'standard — + CVE/misconfig sweep', 'deep' => 'deep — + performance &amp; active tests'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(old('scan_depth', $target->scan_depth ?? 'standard') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Advanced: per-module toggles --}}
        @php
            $selected = old('enabled_modules', $target->enabled_modules) ?: array_keys($modules);
            $isAdmin = auth()->user()?->isAdmin();
        @endphp
        <details class="rounded-2xl border border-edge bg-panel/60 p-6" {{ old('enabled_modules') ? 'open' : '' }}>
            <summary class="mono text-xs text-slate-400 cursor-pointer select-none">advanced — choose which checks run</summary>
            <div class="grid sm:grid-cols-2 gap-2 mt-4">
                @foreach ($modules as $slug => $cfg)
                    @php $intrusive = data_get($cfg, 'intrusive') === true; @endphp
                    @if (! $intrusive || $isAdmin)
                        <label class="flex items-start gap-2 mono text-xs {{ $intrusive ? 'text-amber-300/90' : 'text-slate-300' }}">
                            <input type="checkbox" name="enabled_modules[]" value="{{ $slug }}"
                                @checked(in_array($slug, $selected, true))
                                class="mt-0.5 rounded bg-ink border-edge text-brandorange focus:ring-0">
                            <span>{{ $cfg['label'] }}@if ($intrusive) <span class="text-amber-400">(active — deep + authorized only)</span>@endif</span>
                        </label>
                    @endif
                @endforeach
            </div>
            <p class="mono text-[11px] text-slate-500 mt-3">leave all checked to run everything the scan depth allows</p>
        </details>

        <div class="flex items-center gap-3">
            <button class="btn btn-primary">{{ $target->exists ? '▸ save' : '▸ add website' }}</button>
            <a href="{{ route('targets.index') }}" class="btn btn-ghost">cancel</a>
        </div>
    </form>
</div>
@endsection
