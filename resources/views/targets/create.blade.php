@extends('layouts.app')
@section('title', $target->exists ? 'Edit target' : 'Add a website')

@section('content')
<div class="max-w-xl mx-auto">
    <h1 class="text-2xl font-semibold tracking-tight mb-2">{{ $target->exists ? 'Edit website' : 'Add a website' }}</h1>
    <p class="text-slate-500 text-sm mb-6">Just the domain. Negahban runs a safe, passive scan — no login or code access needed.</p>

    <form method="POST" action="{{ $target->exists ? route('targets.update', $target) : route('targets.store') }}" class="space-y-6">
        @csrf
        @if ($target->exists) @method('PUT') @endif

        <div class="rounded-2xl border border-edge bg-panel/60 p-6">
            <label class="block text-sm text-slate-400 mb-1">Website URL</label>
            <input name="url" type="url" inputmode="url" placeholder="https://example.com"
                value="{{ old('url', $target->url) }}" required autofocus
                class="w-full rounded-lg bg-ink border border-edge px-3 py-2.5 focus:border-brandorange focus:ring-0">
            @error('url')<p class="text-sm text-rose-400 mt-1">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500 mt-2">Include <code class="text-slate-400">https://</code>. Checks: security headers, TLS, exposed files/secrets, broken links &amp; front-end issues.</p>
        </div>

        <div class="flex items-center gap-3">
            <button class="rounded-lg bg-brandorange text-ink font-semibold px-5 py-2.5 hover:brightness-110">
                {{ $target->exists ? 'Save' : 'Add website' }}
            </button>
            <a href="{{ route('targets.index') }}" class="text-slate-400 hover:text-white text-sm">Cancel</a>
        </div>
    </form>
</div>
@endsection
