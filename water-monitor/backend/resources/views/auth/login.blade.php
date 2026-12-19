@extends('layouts.app')

@section('title', 'Sign in · Smart Water Monitor')

@section('content')
    <div class="mx-auto grid max-w-5xl gap-8 py-6 lg:grid-cols-2 lg:items-center">
        <div class="hidden lg:block">
            <p class="text-xs font-semibold uppercase tracking-[0.28em] text-cyan-300/80">IoT · AI predictive monitoring</p>
            <h1 class="mt-4 text-4xl font-semibold leading-tight text-white">
                Know your water<br>before the bill does.
            </h1>
            <p class="mt-4 max-w-md text-sm leading-relaxed text-slate-400">
                Real-time flow from ESP32 nodes, monthly budget forecasting and leak alerts for
                landlords managing multiple units.
            </p>

            <ul class="mt-8 space-y-3 text-sm text-slate-300">
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>Live L/min and month-to-date tracking</li>
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>Predictive month-end forecast (WMA + trend)</li>
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>DeepSeek diagnosis and recommendations</li>
            </ul>
        </div>

        <div class="card p-6 sm:p-8">
            <h2 class="text-xl font-semibold text-white">Sign in</h2>
            <p class="mt-1 text-sm text-slate-400">Use your houseowner or resident account.</p>

            <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
                @csrf
                @error('email')
                    <div class="rounded-xl border border-rose-400/30 bg-rose-400/10 px-3 py-2 text-xs text-rose-200">{{ $message }}</div>
                @enderror
                <div>
                    <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Email</label>
                    <input id="email-input" type="email" name="email" value="{{ old('email') }}" required autofocus
                           autocomplete="username"
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white placeholder-slate-600 outline-none focus:border-cyan-400/60 focus:ring-2 focus:ring-cyan-400/20"
                           placeholder="owner@water.test">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Password</label>
                    <input id="password-input" type="password" name="password" required
                           autocomplete="current-password"
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white placeholder-slate-600 outline-none focus:border-cyan-400/60 focus:ring-2 focus:ring-cyan-400/20"
                           placeholder="••••••••">
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-400">
                    <input type="checkbox" name="remember" class="rounded border-white/20 bg-slate-950">
                    Remember me
                </label>
                <button class="w-full rounded-xl bg-gradient-to-r from-cyan-400 to-blue-500 px-4 py-2.5 text-sm font-semibold text-slate-950 shadow-lg shadow-cyan-500/20 hover:from-cyan-300 hover:to-blue-400">
                    Sign in
                </button>
            </form>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" class="js-demo-fill rounded-lg border border-white/10 px-2 py-2 text-[11px] text-slate-300 hover:bg-white/5"
                        data-email="owner@water.test" data-password="password">
                    Fill houseowner demo
                </button>
                <button type="button" class="js-demo-fill rounded-lg border border-white/10 px-2 py-2 text-[11px] text-slate-300 hover:bg-white/5"
                        data-email="resident@water.test" data-password="password">
                    Fill resident demo
                </button>
            </div>

            <p class="mt-5 text-center text-xs text-slate-500">
                No account? <a href="{{ route('register') }}" class="text-cyan-300 hover:text-cyan-200">Create one</a>
            </p>

            <div class="mt-6 rounded-xl border border-white/10 bg-slate-950/40 p-3 text-[11px] text-slate-400">
                <p class="font-semibold text-slate-300">Demo accounts</p>
                <p class="mt-1 font-mono text-cyan-200/90">owner@water.test · password</p>
                <p class="font-mono text-cyan-200/90">resident@water.test · password</p>
                <p class="mt-2 text-slate-500">
                    Use <span class="text-slate-300">http://</span> on the LAN address
                    (not https) — the dev server speaks plain HTTP.
                </p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.js-demo-fill').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('email-input').value = button.dataset.email;
            document.getElementById('password-input').value = button.dataset.password;
            document.getElementById('password-input').focus();
        });
    });
</script>
@endpush
