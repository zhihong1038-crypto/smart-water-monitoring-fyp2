<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Smart Water Monitor')</title>
    <script src="{{ asset('vendor/tailwind.js') }}"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        aqua: {
                            300: '#67e8f9', 400: '#22d3ee', 500: '#06b6d4', 600: '#0891b2'
                        }
                    }
                }
            }
        }
    </script>
    <script src="{{ asset('vendor/chart.umd.min.js') }}"></script>
    <style>
        body { font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
        .card { @apply rounded-2xl border border-white/10 bg-white/[0.04] backdrop-blur-sm; }
    </style>
</head>
<body class="h-full text-slate-200 antialiased">
<div class="min-h-full bg-[radial-gradient(1200px_600px_at_20%_-10%,rgba(8,145,178,0.18),transparent),radial-gradient(900px_500px_at_100%_0%,rgba(59,130,246,0.12),transparent)]">
    @auth
        <header class="sticky top-0 z-40 border-b border-white/10 bg-slate-950/70 backdrop-blur">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-cyan-400 to-blue-600 text-slate-950 shadow-lg shadow-cyan-500/20">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3s6 6.2 6 10.5a6 6 0 1 1-12 0C6 9.2 12 3 12 3Z"/>
                        </svg>
                    </span>
                    <span>
                        <span class="block whitespace-nowrap text-[13px] font-semibold tracking-wide text-white sm:text-sm">Smart Water Monitor</span>
                        <span class="hidden text-[11px] uppercase tracking-[0.18em] text-cyan-300/70 sm:block">IoT · AI predictive</span>
                    </span>
                </a>

                <div class="flex items-center gap-2 text-sm">
                    <a href="{{ route('dashboard') }}" class="hidden whitespace-nowrap rounded-lg px-3 py-2 text-slate-300 hover:bg-white/5 hover:text-white sm:block">Dashboard</a>
                    <span class="hidden rounded-lg border border-white/10 px-3 py-1.5 text-xs text-slate-400 sm:block">
                        {{ auth()->user()->role }} · {{ auth()->user()->name }}
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="whitespace-nowrap rounded-lg border border-white/10 px-3 py-1.5 text-xs text-slate-300 hover:bg-white/5">Sign out</button>
                    </form>
                </div>
            </div>
        </header>
    @endauth

    <main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 sm:py-8">
        @if (session('status'))
            <div class="mb-5 rounded-xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        @if (session('device_token'))
            <div class="mb-5 rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-4 text-sm text-amber-100">
                <p class="font-semibold text-amber-200">Device token for {{ session('device_serial') }} — shown once</p>
                <p class="mt-1 text-amber-100/80">Paste it into the firmware's <code>DEVICE_TOKEN</code> constant, or into the simulator's <code>DEVICE_TOKEN</code> env var.</p>
                <code class="mt-3 block overflow-x-auto rounded-lg bg-slate-950/70 px-3 py-2 font-mono text-xs text-cyan-200">{{ session('device_token') }}</code>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-5 rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="mx-auto max-w-7xl px-4 pb-8 text-[11px] text-slate-600 sm:px-6">
        Smart Water Consumption &amp; AI Predictive Monitoring · Final Year Project · data shown is from the bench rig.
    </footer>
</div>
@stack('scripts')
</body>
</html>
