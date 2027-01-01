@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
<div class="min-h-[74vh] grid place-items-center">
    <div class="w-full max-w-sm">
        <div class="flex items-center gap-3 mb-8 justify-center">
            <span class="inline-grid place-items-center h-11 w-11 rounded-xl bg-brandorange/15 ring-1 ring-brandorange/40 text-brandorange text-xl font-bold">ن</span>
            <div>
                <div class="mono text-xl font-semibold tracking-tight text-white">negahban<span class="text-brandorange">_</span></div>
                <div class="mono text-[11px] text-slate-500 flex items-center gap-1.5">
                    <span class="h-1.5 w-1.5 rounded-full bg-term pulse"></span> fleet security console
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('login') }}" class="rounded-2xl border border-edge bg-panel/70 p-6 space-y-4">
            @csrf
            <div class="mono text-[11px] text-slate-500 border-b border-edge/60 pb-3 -mt-1">authenticate to continue</div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">email</label>
                <input name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">password</label>
                <input name="password" type="password" required autocomplete="current-password"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
            </div>
            @error('email')
                <p class="mono text-sm text-rose-400">{{ $message }}</p>
            @enderror
            <label class="flex items-center gap-2 mono text-xs text-slate-400">
                <input type="checkbox" name="remember" class="rounded bg-ink border-edge text-brandorange focus:ring-0"> remember me
            </label>
            <button class="btn btn-primary w-full justify-center py-3">▸ sign in</button>
        </form>

        @if (config('negahban.invite_code'))
            <p class="mono text-[11px] text-slate-500 text-center mt-4">
                have an invite code?
                <a href="{{ route('register') }}" class="text-cyanx hover:text-white">create an account</a>
            </p>
        @endif
    </div>
</div>
@endsection
