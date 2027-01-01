@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
<div class="min-h-[70vh] grid place-items-center">
    <div class="w-full max-w-sm">
        <div class="flex items-center gap-3 mb-8 justify-center">
            <span class="inline-grid place-items-center h-11 w-11 rounded-xl bg-brandorange/15 ring-1 ring-brandorange/40 text-brandorange text-xl font-bold">ن</span>
            <div>
                <div class="text-xl font-semibold tracking-tight">Negahban</div>
                <div class="text-xs text-slate-500">Fleet security watchman</div>
            </div>
        </div>

        <form method="POST" action="{{ route('login') }}" class="rounded-2xl border border-edge bg-panel/70 p-6 space-y-4">
            @csrf
            <div>
                <label class="block text-sm text-slate-400 mb-1">Email</label>
                <input name="email" type="email" value="{{ old('email') }}" required autofocus
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 focus:border-brandorange focus:ring-0">
            </div>
            <div>
                <label class="block text-sm text-slate-400 mb-1">Password</label>
                <input name="password" type="password" required
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 focus:border-brandorange focus:ring-0">
            </div>
            @error('email')
                <p class="text-sm text-rose-400">{{ $message }}</p>
            @enderror
            <label class="flex items-center gap-2 text-sm text-slate-400">
                <input type="checkbox" name="remember" class="rounded bg-ink border-edge text-brandorange focus:ring-0"> Remember me
            </label>
            <button class="w-full rounded-lg bg-brandorange text-ink font-semibold py-2.5 hover:brightness-110 transition">
                Sign in
            </button>
        </form>
    </div>
</div>
@endsection
