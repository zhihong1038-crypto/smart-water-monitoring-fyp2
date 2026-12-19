@extends('layouts.app')

@section('title', $unit->name.' · Water status')

@section('content')
    @php
        $palette = [
            'normal' => ['dot' => 'bg-emerald-400', 'text' => 'text-emerald-300', 'ring' => 'ring-emerald-400/20'],
            'attention' => ['dot' => 'bg-amber-300', 'text' => 'text-amber-300', 'ring' => 'ring-amber-300/20'],
            'leak' => ['dot' => 'bg-rose-400', 'text' => 'text-rose-300', 'ring' => 'ring-rose-400/20'],
            'offline' => ['dot' => 'bg-slate-500', 'text' => 'text-slate-400', 'ring' => 'ring-slate-500/20'],
        ][$status['key']];

        $today = round($summary['today_litres'] ?? 0, 1);
        $month = round($summary['month_to_date_litres'] ?? 0, 1);
        $percent = (int) round($summary['percent_used'] ?? 0);
    @endphp

    <div class="mx-auto max-w-xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold text-white">{{ $unit->name }}</h1>
                <p class="mt-0.5 text-xs text-slate-500">{{ $unit->code }} · {{ $unit->location }}</p>
            </div>
            <p class="shrink-0 text-[11px] text-slate-500" id="updated">just now</p>
        </div>

        <section class="card mt-4 p-6 ring-1 {{ $palette['ring'] }}" role="status" aria-live="polite">
            <div class="flex items-center gap-2.5">
                <span id="status-dot" class="h-2.5 w-2.5 rounded-full {{ $palette['dot'] }}" aria-hidden="true"></span>
                <p class="text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-500">Current status</p>
            </div>

            <p id="status-label" class="mt-3 text-2xl font-semibold leading-tight {{ $palette['text'] }}">{{ $status['label'] }}</p>
            <p id="status-message" class="mt-2 text-sm leading-relaxed text-slate-400">{{ $status['message'] }}</p>

            <div class="mt-6 grid grid-cols-2 gap-3">
                <div class="rounded-xl border border-white/10 bg-slate-950/40 px-4 py-3">
                    <p class="text-[10px] uppercase tracking-[0.16em] text-slate-500">Used today</p>
                    <p class="mt-1 text-xl font-semibold text-white"><span id="kpi-today">{{ $today }}</span><span class="ml-1 text-xs font-normal text-slate-400">L</span></p>
                </div>
                <div class="rounded-xl border border-white/10 bg-slate-950/40 px-4 py-3">
                    <p class="text-[10px] uppercase tracking-[0.16em] text-slate-500">This month</p>
                    <p class="mt-1 text-xl font-semibold text-white"><span id="kpi-pct">{{ $percent }}</span><span class="ml-0.5 text-xs font-normal text-slate-400">%</span></p>
                    <p class="mt-0.5 text-[11px] text-slate-500"><span id="kpi-month">{{ $month }}</span> L of {{ number_format($unit->monthly_limit_litres, 0) }} L</p>
                </div>
            </div>
        </section>

        @if ($alerts->isNotEmpty())
            <section class="mt-4 space-y-2" aria-label="Things to check">
                @foreach ($alerts->take(2) as $alert)
                    <div class="card flex items-start gap-3 p-4">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $alert->severity === 'critical' ? 'bg-rose-400' : 'bg-amber-300' }}" aria-hidden="true"></span>
                        <div class="min-w-0">
                            <p class="text-[11px] uppercase tracking-[0.14em] text-slate-500">{{ str_replace('_', ' ', $alert->type) }}</p>
                            <p class="mt-0.5 text-sm leading-snug text-slate-200">{{ \Illuminate\Support\Str::limit($alert->message, 140) }}</p>
                            <p class="mt-1 text-[11px] text-slate-500">{{ $alert->detected_at->diffForHumans() }}</p>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <div class="mt-6 flex flex-col gap-2 sm:flex-row">
            <a href="{{ route('units.details', $unit) }}"
               class="inline-flex min-h-[44px] flex-1 items-center justify-center rounded-xl border border-white/10 px-4 text-sm font-medium text-slate-200 transition-colors hover:border-cyan-400/40 hover:bg-white/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400/60">
                More details
            </a>
        </div>

        <p class="mt-4 text-center text-[11px] text-slate-600">
            @if ($device)
                Last reading {{ $device->last_seen_at?->diffForHumans() ?? 'never' }} ·
                {{ $device->isOnline() ? 'sensor online' : 'sensor offline' }}
            @else
                No sensor paired yet
            @endif
        </p>
    </div>

    <script>
        (() => {
            if (typeof document === 'undefined' || !document.querySelector) return;
            const liveUrl = @json(route('units.live', $unit, absolute: false));
            const stateClasses = {
                normal: ['bg-emerald-400', 'text-emerald-300'],
                attention: ['bg-amber-300', 'text-amber-300'],
                leak: ['bg-rose-400', 'text-rose-300'],
                offline: ['bg-slate-500', 'text-slate-300'],
            };
            const dot = document.getElementById('status-dot');
            const label = document.getElementById('status-label');
            const message = document.getElementById('status-message');
            const today = document.getElementById('kpi-today');
            const month = document.getElementById('kpi-month');
            const pct = document.getElementById('kpi-pct');
            const updated = document.getElementById('updated');
            if (!dot || !label) return;

            const paint = (status) => {
                const [dotClass, textClass] = stateClasses[status.key] || stateClasses.offline;
                dot.className = 'h-2.5 w-2.5 rounded-full ' + dotClass;
                label.className = 'mt-3 text-2xl font-semibold leading-tight ' + textClass;
                label.textContent = status.label;
                message.textContent = status.message;
            };

            const refresh = async () => {
                try {
                    const res = await fetch(liveUrl, { headers: { Accept: 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data.status) paint(data.status);
                    if (data.summary) {
                        today.textContent = (data.summary.today_litres ?? 0).toFixed(1);
                        month.textContent = (data.summary.month_to_date_litres ?? 0).toFixed(1);
                        pct.textContent = Math.round(data.summary.percent_used ?? 0);
                    }
                    updated.textContent = 'updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                } catch (_) { /* keep the last known state */ }
            };

            setInterval(refresh, 15000);
        })();
    </script>
@endsection
