@extends('layouts.app')

@section('title', 'Dashboard · Smart Water Monitor')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.24em] text-cyan-300/80">Portfolio overview</p>
            <h1 class="mt-1 text-2xl font-semibold text-white">Water usage at a glance</h1>
            <p class="mt-1 text-sm text-slate-400">{{ now()->format('l, j F Y · H:i') }} · {{ $totals['online'] }}/{{ $totals['units'] }} sensors online</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('units.show', $summaries->first()['unit_id'] ?? 0) }}"
               class="rounded-xl border border-white/10 px-4 py-2 text-sm text-slate-300 hover:bg-white/5 {{ $summaries->isEmpty() ? 'pointer-events-none opacity-40' : '' }}">
                Open live view
            </a>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5">
            <p class="text-xs uppercase tracking-wide text-slate-400">Used today</p>
            <p class="mt-2 text-3xl font-semibold text-white">{{ number_format($totals['today'], 1) }}<span class="ml-1 text-base font-normal text-slate-400">L</span></p>
            <p class="mt-1 text-xs text-slate-500">across {{ $totals['units'] }} units</p>
        </div>
        <div class="card p-5">
            <p class="text-xs uppercase tracking-wide text-slate-400">This month</p>
            <p class="mt-2 text-3xl font-semibold text-white">{{ number_format($totals['month'], 0) }}<span class="ml-1 text-base font-normal text-slate-400">L</span></p>
            <p class="mt-1 text-xs text-slate-500">of {{ number_format($totals['limit'], 0) }} L contracted</p>
        </div>
        <div class="card p-5">
            <p class="text-xs uppercase tracking-wide text-slate-400">Active alerts</p>
            <p class="mt-2 text-3xl font-semibold {{ $alerts->count() ? 'text-rose-300' : 'text-emerald-300' }}">{{ $alerts->count() }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $alerts->where('severity', 'critical')->count() }} critical</p>
        </div>
        <div class="card p-5">
            <p class="text-xs uppercase tracking-wide text-slate-400">Est. bill this month</p>
            <p class="mt-2 text-3xl font-semibold text-white">RM {{ number_format($totals['cost'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">projected RM {{ number_format($totals['projected_cost'], 2) }} · @ RM {{ config('water.tariff_per_m3') }}/m³</p>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Sub-units</h2>
                <span class="text-xs text-slate-500">{{ $summaries->count() }} total</span>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                @forelse ($summaries as $unit)
                    @php
                        $pct = min(100, $unit['percent_used']);
                        $bar = $pct >= 100 ? 'from-rose-400 to-rose-600' : ($pct >= 75 ? 'from-amber-300 to-orange-500' : 'from-cyan-400 to-blue-500');
                    @endphp
                    <a href="{{ route('units.show', $unit['unit_id']) }}" class="card group p-5 transition hover:border-cyan-400/40 hover:bg-white/[0.06]">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-white">{{ $unit['name'] }}</p>
                                <p class="text-xs text-slate-500">{{ $unit['code'] }} · {{ $unit['resident'] ?? 'Vacant unit' }}</p>
                            </div>
                            <span class="flex items-center gap-1.5 rounded-full border border-white/10 px-2 py-1 text-[10px] {{ $unit['is_online'] ? 'text-emerald-300' : 'text-slate-500' }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $unit['is_online'] ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                {{ $unit['is_online'] ? 'online' : 'offline' }}
                            </span>
                        </div>

                        <div class="mt-4 flex items-end justify-between">
                            <div>
                                <p class="text-2xl font-semibold text-white">{{ number_format($unit['month_to_date_litres'], 0) }}<span class="text-sm font-normal text-slate-400"> L</span></p>
                                <p class="text-[11px] text-slate-500">month to date · {{ number_format($unit['current_flow_lpm'], 2) }} L/min now</p>
                            </div>
                            @if ($unit['active_alerts'])
                                <span class="rounded-full bg-rose-500/15 px-2 py-1 text-[10px] font-semibold text-rose-300">{{ $unit['active_alerts'] }} alert{{ $unit['active_alerts'] > 1 ? 's' : '' }}</span>
                            @endif
                        </div>

                        <div class="mt-4">
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/10">
                                <div class="h-full rounded-full bg-gradient-to-r {{ $bar }}" style="width: {{ $pct }}%"></div>
                            </div>
                            <div class="mt-2 flex justify-between text-[11px] text-slate-500">
                                <span>{{ number_format($pct, 0) }}% of {{ number_format($unit['monthly_limit_litres'], 0) }} L</span>
                                <span class="text-slate-200 group-hover:text-cyan-300">
                                    @if ($unit['forecast'])
                                        RM {{ number_format(($unit['month_to_date_litres'] / 1000) * (float) config('water.tariff_per_m3', 2.16), 2) }}
                                    @endif
                                </span>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="card p-6 text-sm text-slate-400 sm:col-span-2">No sub-units yet. Create one below to start monitoring.</div>
                @endforelse
            </div>

            @if (auth()->user()->isHouseowner())
                <details class="card mt-4 p-5">
                    <summary class="cursor-pointer text-sm font-medium text-cyan-300">+ Add a sub-unit</summary>
                    <form method="POST" action="{{ route('units.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                        @csrf
                        <input name="name" required placeholder="Unit name (e.g. C-03-02)" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                        <input name="code" placeholder="Code (e.g. C302)" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                        <input name="location" placeholder="Location / block" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                        <input name="monthly_limit_litres" type="number" min="1" step="100" required placeholder="Monthly limit (litres)" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                        <button class="rounded-xl bg-cyan-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-300 sm:col-span-2">Create sub-unit</button>
                    </form>
                </details>
            @endif
        </div>

        <div>
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Active alerts</h2>
                <span class="text-xs text-slate-500">latest</span>
            </div>

            <div class="card divide-y divide-white/5">
                @forelse ($alerts as $alert)
                    <div class="p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide {{ $alert->severity === 'critical' ? 'text-rose-300' : ($alert->severity === 'warning' ? 'text-amber-300' : 'text-slate-400') }}">
                                    {{ str_replace('_', ' ', $alert->type) }}
                                </p>
                                <p class="mt-1 text-sm text-slate-300">{{ $alert->message }}</p>
                                <p class="mt-1 text-[11px] text-slate-500">
                                    {{ $alert->subUnit?->name }} · {{ $alert->detected_at?->diffForHumans() }}
                                    @if ($alert->estimated_cost) · est. RM {{ number_format($alert->estimated_cost, 2) }}@endif
                                </p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('alerts.ack', $alert) }}" class="mt-2">
                            @csrf
                            <button class="rounded-lg border border-white/10 px-2.5 py-1 text-[11px] text-slate-300 hover:bg-white/5">Acknowledge</button>
                        </form>
                    </div>
                @empty
                    <div class="p-5 text-sm text-slate-400">No active alerts. Everything looks normal.</div>
                @endforelse
            </div>

            <div class="card mt-4 p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">How the AI works</p>
                <p class="mt-2 text-xs leading-relaxed text-slate-400">
                    Forecasts use a weighted moving average plus a 7-day trend. Leaks are flagged by
                    continuous-flow, night-flow and relay/flow contradiction rules. DeepSeek writes the
                    diagnosis and recommendations from those computed numbers.
                </p>
            </div>
        </div>
    </div>
@endsection
