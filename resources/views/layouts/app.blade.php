<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['fa','ps','ar','ur']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>@yield('title', 'Negahban') · نگهبان</title>
    <script src="https://cdn.tailwindcss.com/3.4.5"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: { extend: {
                colors: {
                    ink: '#080b11', panel: '#0f1520', panel2: '#131c2b',
                    edge: '#1c2636', edge2: '#263449',
                    brandorange: '#ff7a1a', term: '#34d399', cyanx: '#38bdf8',
                },
                fontFamily: {
                    sans: ['Inter','system-ui','sans-serif'],
                    mono: ['"JetBrains Mono"','ui-monospace','monospace'],
                },
            } }
        }
    </script>
    <style>
        :root { color-scheme: dark; }
        body {
            background:
                radial-gradient(900px 500px at 82% -8%, rgba(255,122,26,.10), transparent 60%),
                radial-gradient(1100px 600px at 10% -10%, rgba(56,189,248,.08), transparent 55%),
                #080b11;
        }
        /* faint technical grid */
        body::before {
            content:''; position:fixed; inset:0; z-index:0; pointer-events:none;
            background-image:
                linear-gradient(rgba(120,160,255,.045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(120,160,255,.045) 1px, transparent 1px);
            background-size:44px 44px;
            -webkit-mask-image: radial-gradient(circle at 50% -5%, #000 0%, transparent 78%);
                    mask-image: radial-gradient(circle at 50% -5%, #000 0%, transparent 78%);
        }
        .wrap { position:relative; z-index:1; }

        /* --- buttons --- */
        .btn {
            display:inline-flex; align-items:center; gap:.45rem; cursor:pointer;
            font-family:'JetBrains Mono',monospace; font-weight:600;
            font-size:.75rem; letter-spacing:.03em; line-height:1;
            padding:.6rem .95rem; border-radius:.55rem;
            border:1px solid transparent; white-space:nowrap;
            transition:transform .12s ease, filter .12s ease, background .12s ease, border-color .12s ease, box-shadow .12s ease;
        }
        .btn:active { transform:translateY(0) scale(.98); }
        .btn-sm { padding:.42rem .7rem; font-size:.7rem; border-radius:.45rem; }
        .btn-primary {
            color:#0a0e14;
            background:linear-gradient(180deg,#ffa155,#ff7a1a 55%,#f26a05);
            box-shadow:0 1px 0 rgba(255,255,255,.25) inset, 0 8px 20px -8px rgba(255,122,26,.65);
        }
        .btn-primary:hover { filter:brightness(1.07); transform:translateY(-1px); }
        .btn-ghost {
            color:#aeb9c9; background:rgba(148,163,184,.05); border-color:#24324a;
        }
        .btn-ghost:hover { color:#fff; border-color:#38507a; background:rgba(148,163,184,.10); }
        .btn-danger {
            color:#fda4af; background:rgba(244,63,94,.07); border-color:rgba(244,63,94,.28);
        }
        .btn-danger:hover { color:#fff; background:rgba(244,63,94,.18); border-color:rgba(244,63,94,.5); }
        .btn-term {
            color:#062b1f;
            background:linear-gradient(180deg,#5eead4,#34d399 60%,#10b981);
            box-shadow:0 1px 0 rgba(255,255,255,.25) inset, 0 8px 20px -8px rgba(52,211,153,.55);
        }
        .btn-term:hover { filter:brightness(1.06); transform:translateY(-1px); }

        .mono { font-family:'JetBrains Mono',monospace; }
        .kbd {
            font-family:'JetBrains Mono',monospace; font-size:.72rem;
            padding:.08rem .35rem; border-radius:.3rem;
            background:rgba(148,163,184,.08); border:1px solid #24324a; color:#9fb0c6;
        }

        /* live status dot */
        .pulse { box-shadow:0 0 0 0 rgba(52,211,153,.5); animation:pulse 2.2s infinite; }
        @keyframes pulse { 70%{ box-shadow:0 0 0 7px rgba(52,211,153,0);} 100%{ box-shadow:0 0 0 0 rgba(52,211,153,0);} }
        @media (prefers-reduced-motion: reduce) { * { animation:none !important; transition:none !important; } }
    </style>
</head>
<body class="min-h-screen bg-ink text-slate-200 font-sans antialiased dark">
@php
    // Shared colour helpers are registered in AppServiceProvider (View::share).
@endphp
<div class="wrap min-h-screen flex flex-col">
    @auth
    <header class="border-b border-edge/70 bg-ink/80 backdrop-blur sticky top-0 z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                <span class="inline-grid place-items-center h-9 w-9 rounded-lg bg-brandorange/15 ring-1 ring-brandorange/40 text-brandorange font-bold">ن</span>
                <span class="leading-tight">
                    <span class="block font-mono font-semibold tracking-tight text-[15px] text-white">negahban<span class="text-brandorange">_</span></span>
                    <span class="hidden sm:flex items-center gap-1.5 text-[10px] uppercase tracking-widest text-slate-500">
                        <span class="h-1.5 w-1.5 rounded-full bg-term pulse"></span> fleet security console
                    </span>
                </span>
            </a>
            <nav class="flex items-center gap-1 text-[13px] font-mono">
                <a href="{{ route('dashboard') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('dashboard') ? 'bg-panel text-white' : 'text-slate-400' }}">fleet</a>
                <a href="{{ route('targets.index') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('targets.*') || request()->routeIs('scans.*') ? 'bg-panel text-white' : 'text-slate-400' }}">targets</a>
                <a href="{{ route('monitors.index') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('monitors.*') ? 'bg-panel text-white' : 'text-slate-400' }}">monitors</a>
                @if (auth()->user()?->isAdmin())
                    <a href="{{ route('admin.users.index') }}" class="px-3 py-2 rounded-md hover:bg-panel {{ request()->routeIs('admin.*') ? 'bg-panel text-white' : 'text-slate-400' }}">users</a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="ms-2">
                    @csrf
                    <button class="px-3 py-2 rounded-md text-slate-500 hover:text-white hover:bg-panel">sign out</button>
                </form>
            </nav>
        </div>
    </header>
    @endauth

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-term/30 bg-term/10 text-term px-4 py-3 text-sm font-mono flex items-center gap-2">
                <span class="text-term">[ok]</span> {{ session('status') }}
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="border-t border-edge/60 py-4 text-center">
        <span class="font-mono text-[11px] text-slate-600">root@negahban:~# scan only what you own or are authorized to test · built for Fida Technologies</span>
    </footer>
</div>
</body>
</html>
