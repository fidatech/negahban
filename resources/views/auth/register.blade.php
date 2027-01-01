@extends('layouts.app')
@section('title', 'Create account')

@section('content')
<div class="min-h-[74vh] grid place-items-center">
    <div class="w-full max-w-sm">
        <div class="flex items-center gap-3 mb-8 justify-center">
            <span class="inline-grid place-items-center h-11 w-11 rounded-xl bg-brandorange/15 ring-1 ring-brandorange/40 text-brandorange text-xl font-bold">ن</span>
            <div>
                <div class="mono text-xl font-semibold tracking-tight text-white">negahban<span class="text-brandorange">_</span></div>
                <div class="mono text-[11px] text-slate-500">invite-only access</div>
            </div>
        </div>

        <form method="POST" action="{{ route('register') }}" class="rounded-2xl border border-edge bg-panel/70 p-6 space-y-4">
            @csrf
            <div class="mono text-[11px] text-slate-500 border-b border-edge/60 pb-3 -mt-1">
                scan only sites you own or are authorized to test
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">name</label>
                <input name="name" type="text" value="{{ old('name') }}" required autofocus
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
                @error('name')<p class="mono text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">email</label>
                <input name="email" type="email" value="{{ old('email') }}" required autocomplete="email"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
                @error('email')<p class="mono text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">password <span class="text-slate-600">(min 10, letters + numbers)</span></label>
                <input name="password" type="password" required autocomplete="new-password"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
                @error('password')<p class="mono text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">confirm password</label>
                <input name="password_confirmation" type="password" required autocomplete="new-password"
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
            </div>
            <div>
                <label class="block mono text-xs text-slate-400 mb-1">invite code</label>
                <input name="invite_code" type="text" required
                    class="w-full rounded-lg bg-ink border border-edge px-3 py-2 text-slate-100 mono text-sm focus:border-brandorange focus:ring-0">
                @error('invite_code')<p class="mono text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full justify-center py-3">▸ create account</button>
        </form>

        <p class="mono text-[11px] text-slate-500 text-center mt-4">
            already have an account?
            <a href="{{ route('login') }}" class="text-cyanx hover:text-white">sign in</a>
        </p>
    </div>
</div>
@endsection
