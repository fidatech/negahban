<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['fa','ps','ar','ur']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Negahban') · نگهبان</title>
    <script src="https://cdn.tailwindcss.com/3.4.5"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: { extend: { colors: {
                ink: '#0b0f17', panel: '#131a26', edge: '#1f2a3a',
                brandnavy: '#0d1b3e', brandorange: '#ff7a1a',
            }, fontFamily: { sans: ['Inter','system-ui','Segoe UI','sans-serif'] } } }
        }
    </script>
    <style>
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; animation: none !important; } }
        body { background: radial-gradient(1200px 600px at 80% -10%, #16233f 0%, #0b0f17 55%); }
    </style>
</head>
<body class="min-h-screen bg-ink text-slate-200 font-sans antialiased dark">
@php
    $sevColor = fn($s) => [
        'critical' => 'text-rose-300 bg-rose-500/15 ring-rose-500/40',
        'high'     => 'text-orange-300 bg-orange-500/15 ring-orange-500/40',
        'medium'   => 'text-amber-300 bg-amber-500/15 ring-amber-500/40',
        'low'      => 'text-sky-300 bg-sky-500/15 ring-sky-500/40',
        'info'     => 'text-slate-300 bg-slate-500/15 ring-slate-500/40',
    ][$s] ?? 'text-slate-300 bg-slate-500/15 ring-slate-500/40';
    $gradeColor = fn($g) => [
        'A' => 'text-emerald-300 bg-emerald-500/15 ring-emerald-500/40',
        'B' => 'text-lime-300 bg-lime-500/15 ring-lime-500/40',
        'C' => 'text-amber-300 bg-amber-500/15 ring-amber-500/40',
        'D' => 'text-orange-300 bg-orange-500/15 ring-orange-500/40',
        'E' => 'text-rose-300 bg-rose-500/15 ring-rose-500/40',
        'F' => 'text-rose-200 bg-rose-600/20 ring-rose-600/50',
    ][$g] ?? 'text-slate-300 bg-slate-500/15 ring-slate-500/40';
@endphp
<div class="min-h-screen flex flex-col">
    @auth
    <header class="border-b border-edge/70 bg-ink/70 backdrop-blur sticky top-0 z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                <span class="inline-grid place-items-center h-9 w-9 rounded-lg bg-brandorange/15 ring-1 ring-brandorange/40 text-brandorange font-bold">ن</span>
                <span class="font-semibold tracking-tight text-lg">Negahban <span class="text-slate-500 font-normal">/ نگهبان</span></span>
            </a>
            <nav class="flex items-center gap-1 text-sm">
                <a href="{{ route('dashboard') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('dashboard') ? 'bg-panel text-white' : 'text-slate-300' }}">Fleet</a>
                <a href="{{ route('targets.index') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('targets.*') || request()->routeIs('scans.*') ? 'bg-panel text-white' : 'text-slate-300' }}">Targets</a>
                <form method="POST" action="{{ route('logout') }}" class="ms-2">
                    @csrf
                    <button class="px-3 py-2 rounded-md text-slate-400 hover:text-white hover:bg-panel">Sign out</button>
                </form>
            </nav>
        </div>
    </header>
    @endauth

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-emerald-500/30 bg-emerald-500/10 text-emerald-300 px-4 py-3 text-sm">
                {{ session('status') }}
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="border-t border-edge/60 py-5 text-center text-xs text-slate-600">
        Negahban · built for Fida Technologies · scan only what you own or are authorized to test
    </footer>
</div>
</body>
</html>
