@extends('layouts.app')

@section('title', $unit->name.' · Smart Water Monitor')

@section('content')
    @php
        $pct = $forecast ? min(100, $forecast['percent_used']) : 0;
        $bar = $pct >= 100 ? 'from-rose-400 to-rose-600' : ($pct >= 75 ? 'from-amber-300 to-orange-500' : 'from-cyan-400 to-blue-500');
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('dashboard') }}" class="text-xs text-slate-500 hover:text-cyan-300">← Portfolio</a>
            <h1 class="mt-1 text-2xl font-semibold text-white">{{ $unit->name }}</h1>
            <p class="mt-1 text-sm text-slate-400">
                {{ $unit->code }} · {{ $unit->location }}
                @if ($unit->resident) · resident: {{ $unit->resident->name }} @else · vacant unit @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span id="online-pill" class="flex items-center gap-1.5 rounded-full border border-white/10 px-3 py-1.5 text-xs {{ ($summary['is_online'] ?? false) ? 'text-emerald-300' : 'text-slate-400' }}">
                <span id="online-dot" class="h-1.5 w-1.5 rounded-full {{ ($summary['is_online'] ?? false) ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                <span id="online-label">{{ ($summary['is_online'] ?? false) ? 'sensor online' : 'sensor offline' }}</span>
            </span>
            <a href="{{ route('units.export', $unit) }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs text-slate-300 hover:bg-white/5">Export CSV</a>
            @if ($device && auth()->user()->isHouseowner())
                @php
                    $relayReported = (bool) $device->relay_state;
                    $relayPending = (bool) $device->desired_relay_state !== $relayReported;
                @endphp
                <button id="relay-btn" data-state="{{ $device->desired_relay_state ? '1' : '0' }}"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold {{ $relayReported ? 'bg-emerald-400 text-slate-950' : 'border border-white/10 text-slate-300 hover:bg-white/5' }}">
                    {{ $relayReported ? 'Pump ON — tap to stop' : 'Pump OFF — tap to start' }}@if ($relayPending) · pending @endif
                </button>
            @endif
        </div>
    </div>

    @if (! $device)
        <div class="card mt-6 p-8 text-center">
            <p class="text-lg font-semibold text-white">No sensor paired to this unit</p>
            <p class="mt-1 text-sm text-slate-400">Open “Device &amp; calibration” below and pair an ESP32 node by serial number.</p>
        </div>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-xs uppercase tracking-wide text-slate-400">Current flow</p>
                <p class="mt-2 text-3xl font-semibold text-white"><span id="kpi-flow">{{ number_format($summary['current_flow_lpm'] ?? 0, 2) }}</span><span class="ml-1 text-base font-normal text-slate-400">L/min</span></p>
                @php
                    $age = $summary['last_reading']['age_seconds'] ?? null;
                    $ageLabel = $age === null
                        ? 'no reading yet'
                        : ($age < 90 ? round($age).'s ago'
                            : ($age < 5400 ? round($age / 60).' min ago'
                                : ($age < 172800 ? round($age / 3600).' h ago'
                                    : round($age / 86400).' days ago')));
                @endphp
                <p class="mt-1 text-xs text-slate-500" id="kpi-age">last reading {{ $ageLabel }}</p>
            </div>
            <div class="card p-5">
                <p class="text-xs uppercase tracking-wide text-slate-400">Used today</p>
                <p class="mt-2 text-3xl font-semibold text-white"><span id="kpi-today">{{ number_format($summary['today_litres'] ?? 0, 1) }}</span><span class="ml-1 text-base font-normal text-slate-400">L</span></p>
                <p class="mt-1 text-xs text-slate-500">relay {{ ($summary['relay_state'] ?? false) ? 'energised' : 'closed' }}</p>
            </div>
            <div class="card p-5">
                <p class="text-xs uppercase tracking-wide text-slate-400">Month to date</p>
                <p class="mt-2 text-3xl font-semibold text-white"><span id="kpi-mtd">{{ number_format($forecast['month_to_date_litres'] ?? 0, 0) }}</span><span class="ml-1 text-base font-normal text-slate-400">L</span></p>
                <p class="mt-1 text-xs text-slate-500"><span id="kpi-pct">{{ number_format($forecast['percent_used'] ?? 0, 0) }}</span>% of {{ number_format($forecast['monthly_limit_litres'] ?? 0, 0) }} L</p>
            </div>
            <div class="card p-5">
                <p class="text-xs uppercase tracking-wide text-slate-400">Projected month end</p>
                <p class="mt-2 text-3xl font-semibold {{ ($forecast['will_exceed'] ?? false) ? 'text-rose-300' : 'text-white' }}"><span id="kpi-proj">{{ number_format($forecast['projected_month_end_litres'] ?? 0, 0) }}</span><span class="ml-1 text-base font-normal text-slate-400">L</span></p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $forecast['confidence'] ?? 'low' }} confidence · trend {{ number_format($forecast['trend_litres_per_day'] ?? 0, 1) }} L/day
                </p>
            </div>
        </div>

        <div class="card mt-4 p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>Monthly budget</span>
                <span><span id="bar-pct">{{ number_format($pct, 0) }}</span>% used</span>
            </div>
            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-white/10">
                <div id="bar-fill" class="h-full rounded-full bg-gradient-to-r {{ $bar }}" style="width: {{ $pct }}%"></div>
            </div>
            <div class="mt-3 flex items-center justify-between border-t border-white/5 pt-3 text-[11px]">
                <span class="text-slate-500">Est. bill this month</span>
                <span class="text-slate-200">
                    RM {{ number_format($bill ?? 0, 2) }}
                    <span class="text-slate-500">· proj. RM {{ number_format($projected_bill ?? 0, 2) }}</span>
                    <span class="text-slate-500">@ RM {{ config('water.tariff_per_m3') }}/m³</span>
                </span>
            </div>
            @if ($forecast && $forecast['days_to_limit'] !== null)
                <p class="mt-2 text-[11px] text-slate-500">
                    At the current forecast the limit is reached in ~{{ number_format($forecast['days_to_limit'], 1) }} days
                    ({{ $forecast['days_observed'] }} days of data observed).
                </p>
            @endif
        </div>

        @if (auth()->user()->isHouseowner())
            @php
                $testState = $test?->state();
                $clock = $testState ? sprintf('%d:%02d', intdiv($testState['seconds_left'], 60), $testState['seconds_left'] % 60) : null;
            @endphp
            <div id="test-card" class="card mt-4 p-5"
                 data-running="{{ $testState ? '1' : '0' }}"
                 data-phase="{{ $testState['phase'] ?? '' }}"
                 data-phase-ends="{{ $testState['phase_ends_at'] ?? '' }}"
                 data-ends="{{ $testState['ends_at'] ?? '' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Leak test (demo)</h2>
                        <p class="mt-1 max-w-xl text-xs leading-relaxed text-slate-400" id="test-copy" aria-live="polite">
                            @if (! $testState)
                                Runs the pump for the first half with the valve closed, then stops it for the second half so you can open the leak and watch the alert appear. Nothing runs until you start it.
                            @elseif ($testState['phase'] === 'normal')
                                Phase 1 of 2 — normal flow. Keep the valve closed; the pump is ON.
                            @else
                                Phase 2 of 2 — open the leak now. The pump is OFF, so any flow is reported as a leak within a minute.
                            @endif
                        </p>
                    </div>
                    <div class="text-right">
                        <p id="test-clock" class="font-mono text-2xl font-semibold {{ $testState ? 'text-cyan-200' : 'text-slate-600' }}">{{ $clock ?? '—:—' }}</p>
                        <p id="test-phase" class="text-[11px] uppercase tracking-[0.16em] text-slate-500">
                            {{ $testState ? ($testState['phase'] === 'normal' ? 'normal flow' : 'leak check') : 'idle' }}
                        </p>
                    </div>
                </div>

                @if (! $testState)
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <label for="test-minutes" class="flex flex-col gap-1 text-[11px] uppercase tracking-[0.14em] text-slate-500">
                            Length per phase
                            <select id="test-minutes" class="min-h-[44px] rounded-xl border border-white/10 bg-slate-950/60 px-3 text-sm text-white outline-none focus:border-cyan-400/60">
                                <option value="1">1 minute</option>
                                <option value="3">3 minutes</option>
                                <option value="5" selected>5 minutes</option>
                                <option value="10">10 minutes</option>
                            </select>
                        </label>
                        <button id="test-start" class="min-h-[44px] rounded-xl bg-cyan-400 px-4 text-sm font-semibold text-slate-950 transition-colors hover:bg-cyan-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-300 disabled:opacity-60">
                            Start test
                        </button>
                        <p class="text-[11px] text-slate-500">Total runtime is twice the length above.</p>
                    </div>
                @else
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button id="test-stop" class="min-h-[44px] rounded-xl border border-rose-400/40 px-4 text-sm font-semibold text-rose-200 transition-colors hover:bg-rose-400/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-300">
                            Stop test
                        </button>
                        <p class="text-[11px] text-slate-500">Alerts created by the test are cleared when it stops.</p>
                    </div>
                @endif
            </div>
        @endif

        <div class="mt-6 grid gap-6 xl:grid-cols-5">
            <div class="space-y-6 xl:col-span-3">
                <div class="card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Flow · last 24 hours</h2>
                        <span class="text-[11px] text-slate-500">live · refresh 5s</span>
                    </div>
                    <div class="mt-4 h-56"><canvas id="flowChart"></canvas></div>
                </div>

                <div class="card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Daily consumption · 30 days</h2>
                        <span class="text-[11px] text-slate-500">litres/day</span>
                    </div>
                    <div class="mt-4 h-56"><canvas id="dailyChart"></canvas></div>
                </div>
            </div>

            <div class="space-y-6 xl:col-span-2">
                <div class="card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">AI diagnosis</h2>
                        <button id="ai-run" class="rounded-lg border border-cyan-400/30 bg-cyan-400/10 px-3 py-1 text-[11px] font-semibold text-cyan-200 hover:bg-cyan-400/20">
                            Run analysis
                        </button>
                    </div>

                    <div id="ai-body" class="mt-4">
                        @if ($insight && $insight->payload)
                            @include('units.partials.insight', ['payload' => $insight->payload, 'model' => $insight->model, 'source' => $insight->model ? 'deepseek' : 'rules', 'generated_at' => $insight->created_at])
                        @else
                            <p class="text-sm text-slate-400">No diagnosis yet. Press “Run analysis” to forecast the month and inspect anomalies.</p>
                            <p class="mt-2 text-[11px] text-slate-500">
                                {{ $aiConfigured ? 'DeepSeek is configured.' : 'DEEPSEEK_API_KEY is empty — the rule-based fallback will be used.' }}
                            </p>
                        @endif
                    </div>

                    <div class="mt-4 border-t border-white/10 pt-4">
                        <label class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Ask the assistant</label>
                        <form id="chat-form" class="mt-2 flex gap-2">
                            <input id="chat-input" placeholder="Why is my bill higher this month?"
                                   class="min-w-0 flex-1 rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                            <button class="rounded-xl bg-white/10 px-3 py-2 text-xs font-semibold text-slate-200 hover:bg-white/15">Ask</button>
                        </form>
                        <div id="chat-answer" class="mt-3 hidden rounded-xl border border-cyan-400/20 bg-cyan-400/5 px-3 py-2 text-xs leading-relaxed text-cyan-100"></div>
                    </div>
                </div>

                <div class="card p-5">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-300">Alerts</h2>
                    <div class="mt-3 divide-y divide-white/5">
                        @forelse ($alerts as $alert)
                            <div class="py-3">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide {{ $alert->severity === 'critical' ? 'text-rose-300' : ($alert->severity === 'warning' ? 'text-amber-300' : 'text-slate-400') }}">
                                        {{ str_replace('_', ' ', $alert->type) }}
                                    </p>
                                    <span class="text-[10px] text-slate-500">{{ $alert->detected_at?->diffForHumans() }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-300">{{ $alert->message }}</p>
                                <div class="mt-1 flex items-center justify-between">
                                    <p class="text-[10px] text-slate-500">
                                        {{ ucfirst($alert->status) }}
                                        @if ($alert->estimated_cost) · est. RM {{ number_format($alert->estimated_cost, 2) }} @endif
                                        @if (data_get($alert->meta, 'auto_shutoff')) · auto-shutoff triggered @endif
                                    </p>
                                    @if ($alert->status === 'active')
                                        <form method="POST" action="{{ route('alerts.ack', $alert) }}">
                                            @csrf
                                            <button class="rounded-md border border-white/10 px-2 py-0.5 text-[10px] text-slate-300 hover:bg-white/5">Acknowledge</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="py-4 text-xs text-slate-400">No alerts recorded for this unit.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <details class="card p-5" {{ $errors->any() ? 'open' : '' }}>
                <summary class="cursor-pointer text-sm font-semibold text-cyan-300">Thresholds &amp; alerts</summary>
                <form method="POST" action="{{ route('units.settings', $unit) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <label class="text-[11px] uppercase tracking-wide text-slate-500 sm:col-span-2">Unit name
                        <input name="name" value="{{ old('name', $unit->name) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500 sm:col-span-2">Location
                        <input name="location" value="{{ old('location', $unit->location) }}" class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Monthly limit (L)
                        <input name="monthly_limit_litres" type="number" min="1" step="100" value="{{ old('monthly_limit_litres', $unit->monthly_limit_litres) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Early warning (%)
                        <input name="warning_percent" type="number" min="10" max="100" value="{{ old('warning_percent', $unit->warning_percent) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Leak threshold (L/min)
                        <input name="leak_threshold_lpm" type="number" step="0.01" min="0.05" value="{{ old('leak_threshold_lpm', $unit->leak_threshold_lpm) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Continuous flow (min)
                        <input name="continuous_flow_minutes" type="number" min="2" max="180" value="{{ old('continuous_flow_minutes', $unit->continuous_flow_minutes) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Night start
                        <input name="night_start" type="time" value="{{ old('night_start', substr($unit->night_start, 0, 5)) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="text-[11px] uppercase tracking-wide text-slate-500">Night end
                        <input name="night_end" type="time" value="{{ old('night_end', substr($unit->night_end, 0, 5)) }}" required class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white outline-none focus:border-cyan-400/60">
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" name="ai_enabled" value="1" @checked($unit->ai_enabled) class="rounded border-white/20 bg-slate-950"> AI diagnosis enabled
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="hidden" name="auto_shutoff_enabled" value="0">
                        <span class="text-[11px] text-slate-500 sm:col-span-2">Pump control is manual only — alerts never switch the pump off.</span>
                    </label>
                    <button class="rounded-xl bg-cyan-400 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-300 sm:col-span-2">Save thresholds</button>
                </form>
            </details>

            <details class="card p-5">
                <summary class="cursor-pointer text-sm font-semibold text-cyan-300">Device &amp; calibration</summary>

                <div class="mt-4 space-y-2 text-xs text-slate-400">
                    <p><span class="text-slate-500">Serial:</span> <span class="font-mono text-slate-200">{{ $device->serial_number }}</span></p>
                    <p><span class="text-slate-500">Firmware:</span> {{ $device->firmware_version ?? '—' }} · <span class="text-slate-500">calibration:</span> {{ $device->pulses_per_litre }} pulses/L</p>
                    <p><span class="text-slate-500">Simulation:</span> ×{{ number_format((float) $device->sim_scale, 1) }} @if ((float) $device->sim_scale > 1)<span class="text-slate-500">(litres/flow scaled; pulses stay raw)</span>@endif</p>
                    <p><span class="text-slate-500">Last seen:</span> {{ $device->last_seen_at?->diffForHumans() ?? 'never' }}</p>
                    <p><span class="text-slate-500">Relay:</span> reported {{ $device->relay_state ? 'ON' : 'OFF' }} · commanded {{ $device->desired_relay_state ? 'ON' : 'OFF' }}</p>
                </div>

                <form method="POST" action="{{ route('units.devices.pair', $unit) }}" class="mt-5 grid gap-2 border-t border-white/10 pt-4 sm:grid-cols-2">
                    @csrf
                    <input name="serial_number" required placeholder="Serial number (e.g. WTR-ESP32-0004)" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60 sm:col-span-2">
                    <input name="name" required placeholder="Device name" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                    <button class="rounded-xl border border-cyan-400/30 bg-cyan-400/10 px-3 py-2 text-xs font-semibold text-cyan-200 hover:bg-cyan-400/20">Pair device</button>
                    <label class="text-[10px] uppercase tracking-wide text-slate-500 sm:col-span-2">Simulation scale
                        <input name="sim_scale" type="number" step="0.1" min="1" max="100" value="{{ old('sim_scale', 6) }}" class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white outline-none focus:border-cyan-400/60">
                        <span class="mt-1 block text-[10px] normal-case tracking-normal text-slate-500">×6 maps a 1.5 L/min rig to ~9 L/min. Use 1 for a real meter.</span>
                    </label>
                </form>

                @if ($device)
                    <form method="POST" action="{{ route('units.devices.scale', [$unit, $device]) }}" class="mt-4 flex items-end gap-2 border-t border-white/10 pt-4">
                        @csrf
                        <label class="flex-1 text-[10px] uppercase tracking-wide text-slate-500">Update simulation scale
                            <input name="sim_scale" type="number" step="0.1" min="1" max="100" value="{{ $device->sim_scale }}" class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white outline-none focus:border-cyan-400/60">
                        </label>
                        <button class="rounded-xl border border-white/10 px-3 py-2 text-xs text-slate-200 hover:bg-white/5">Update</button>
                    </form>
                @endif

            </details>
        </div>
    @endif

    @if (auth()->user()->isHouseowner())
        <details class="card mt-4 p-5">
            <summary class="cursor-pointer text-sm font-semibold text-cyan-300">Residents @if ($unit->resident)<span class="text-slate-500">· {{ $unit->resident->name }}</span>@endif</summary>
                    <form method="POST" action="{{ route('units.resident', $unit) }}" class="mt-4 grid gap-2 border-t border-white/10 pt-4 sm:grid-cols-2">
                        @csrf
                        <input name="email" type="email" placeholder="Tenant email to assign" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                        <button class="rounded-xl border border-white/10 px-3 py-2 text-xs text-slate-200 hover:bg-white/5">Assign resident</button>
                    </form>

                    @if ($unit->resident)
                        <form method="POST" action="{{ route('units.resident.update', $unit) }}" class="mt-4 grid gap-2 border-t border-white/10 pt-4 sm:grid-cols-2">
                            @csrf
                            @method('PUT')
                            <p class="text-[10px] uppercase tracking-wide text-slate-500 sm:col-span-2">Resident details</p>
                            <input name="name" required value="{{ old('name', $unit->resident->name) }}" placeholder="Resident name" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                            <input name="phone" value="{{ old('phone', $unit->resident->phone) }}" placeholder="Phone" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-xs text-white placeholder-slate-500 outline-none focus:border-cyan-400/60">
                            <button class="rounded-xl bg-cyan-400 px-3 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-300 sm:col-span-2">Update resident</button>
                        </form>
                    @endif
        </details>
    @endif


    @if (auth()->user()->isHouseowner())
    <script>
        (() => {
            const card = document.getElementById('test-card');
            if (!card) return;

            const startUrl = @json(route('units.test.start', $unit, absolute: false));
            const stopUrl = @json(route('units.test.stop', $unit, absolute: false));
            const liveUrl = @json(route('units.live', $unit, absolute: false));
            const csrf = document.querySelector('meta[name="csrf-token"]').content;

            const clock = document.getElementById('test-clock');
            const phaseLabel = document.getElementById('test-phase');
            const copy = document.getElementById('test-copy');
            const start = document.getElementById('test-start');
            const stop = document.getElementById('test-stop');

            const pad = (n) => String(n).padStart(2, '0');
            let phaseEnds = card.dataset.phaseEnds ? Date.parse(card.dataset.phaseEnds) : null;
            let testEnds = card.dataset.ends ? Date.parse(card.dataset.ends) : null;
            let reloading = false;

            const tick = () => {
                if (card.dataset.running !== '1' || !phaseEnds) return;
                const left = Math.max(0, Math.round((phaseEnds - Date.now()) / 1000));
                clock.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
                clock.className = 'font-mono text-2xl font-semibold ' + (left <= 30 ? 'text-amber-300' : 'text-cyan-200');

                const phaseDone = Date.now() >= phaseEnds;
                const allDone = testEnds && Date.now() >= testEnds;

                if ((phaseDone || allDone) && !reloading) {
                    reloading = true;
                    setTimeout(() => location.reload(), 1200);
                }
            };

            const startTest = async () => {
                if (start) { start.disabled = true; start.textContent = 'Starting…'; }
                try {
                    const minutes = document.getElementById('test-minutes')?.value ?? '5';
                    const res = await fetch(startUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ minutes: Number(minutes) }),
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    location.reload();
                } catch (error) {
                    if (start) { start.disabled = false; start.textContent = 'Start test'; }
                    if (copy) copy.textContent = 'Could not start the test (' + error.message + '). Try again.';
                }
            };

            const stopTest = async () => {
                if (stop) { stop.disabled = true; stop.textContent = 'Stopping…'; }
                try {
                    const res = await fetch(stopUrl, {
                        method: 'DELETE',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    location.reload();
                } catch (error) {
                    if (stop) { stop.disabled = false; stop.textContent = 'Stop test'; }
                    if (copy) copy.textContent = 'Could not stop the test (' + error.message + '). Try again.';
                }
            };

            start?.addEventListener('click', startTest);
            stop?.addEventListener('click', stopTest);
            setInterval(tick, 1000);
            tick();

            // Keep the countdown aligned with the server (phase changes, cancels).
            setInterval(async () => {
                if (card.dataset.running !== '1') return;
                try {
                    const res = await fetch(liveUrl, { headers: { Accept: 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (!data.test && !reloading) { reloading = true; location.reload(); return; }
                    if (data.test) {
                        phaseEnds = Date.parse(data.test.phase_ends_at);
                        testEnds = Date.parse(data.test.ends_at);
                        phaseLabel.textContent = data.test.phase === 'normal' ? 'normal flow' : 'leak check';
                    }
                } catch (_) { /* ignore */ }
            }, 10000);
        })();
    </script>
    @endif

@endsection

@push('scripts')
<script>
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const unitId = {{ $unit->id }};
    const liveUrl = @json(route('units.live', $unit, absolute: false));
    const aiUrl = @json(route('units.ai', $unit, absolute: false));
    const chatUrl = @json(route('units.chat', $unit, absolute: false));
    const relayUrl = @json(route('units.relay', $unit, absolute: false));

    const chartFont = { family: 'ui-sans-serif, system-ui', size: 10 };
    Chart.defaults.color = '#94a3b8';

    let buckets = @json($buckets);
    let daily = @json($daily);

    const flowCtx = document.getElementById('flowChart');
    let flowChart = null;

    if (flowCtx) {
        flowChart = new Chart(flowCtx, {
            type: 'line',
            data: {
                labels: buckets.map(b => new Date(b.t).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })),
                datasets: [{
                    label: 'L/min',
                    data: buckets.map(b => b.flow_lpm),
                    borderColor: '#22d3ee',
                    backgroundColor: 'rgba(34,211,238,0.12)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 0,
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { color: 'rgba(255,255,255,0.04)' }, ticks: { maxTicksLimit: 8, font: chartFont } },
                    y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.06)' }, ticks: { font: chartFont } }
                }
            }
        });

        new Chart(document.getElementById('dailyChart'), {
            type: 'bar',
            data: {
                labels: daily.map(d => d.date.slice(5)),
                datasets: [{
                    label: 'Litres',
                    data: daily.map(d => d.litres),
                    backgroundColor: daily.map(d => d.litres > 300 ? 'rgba(251,113,133,0.55)' : 'rgba(34,211,238,0.45)'),
                    borderRadius: 3,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 10, font: chartFont } },
                    y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.06)' }, ticks: { font: chartFont } }
                }
            }
        });
    }

    // ---- live polling -------------------------------------------------------
    async function refreshLive() {
        if (!document.getElementById('kpi-flow')) return;

        try {
            const res = await fetch(liveUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.summary) return;

            document.getElementById('kpi-flow').textContent = Number(data.summary.current_flow_lpm).toFixed(2);
            document.getElementById('kpi-today').textContent = Number(data.summary.today_litres).toFixed(1);
            document.getElementById('kpi-mtd').textContent = Math.round(data.summary.forecast.month_to_date_litres).toLocaleString();
            document.getElementById('kpi-pct').textContent = Math.round(data.summary.forecast.percent_used);
            document.getElementById('kpi-proj').textContent = Math.round(data.summary.forecast.projected_month_end_litres).toLocaleString();

            const age = data.summary.last_reading?.age_seconds;
            const ageLabel = age === null || age === undefined
                ? 'no reading yet'
                : (age < 90 ? Math.round(age) + 's ago'
                    : (age < 5400 ? Math.round(age / 60) + ' min ago'
                        : (age < 172800 ? Math.round(age / 3600) + ' h ago'
                            : Math.round(age / 86400) + ' days ago')));
            document.getElementById('kpi-age').textContent = 'last reading ' + ageLabel;

            const pct = Math.min(100, data.summary.forecast.percent_used);
            document.getElementById('bar-pct').textContent = Math.round(pct);
            document.getElementById('bar-fill').style.width = pct + '%';

            const online = data.summary.is_online;
            document.getElementById('online-label').textContent = online ? 'sensor online' : 'sensor offline';
            document.getElementById('online-dot').className = 'h-1.5 w-1.5 rounded-full ' + (online ? 'bg-emerald-400' : 'bg-slate-600');

            const relay = document.getElementById('relay-btn');
            if (relay && data.summary) {
                const reported = !!data.summary.relay_state;
                const desired = data.summary.desired_relay_state === undefined ? reported : !!data.summary.desired_relay_state;
                relay.dataset.state = desired ? '1' : '0';
                relay.textContent = (reported ? 'Pump ON — tap to stop' : 'Pump OFF — tap to start') + (desired !== reported ? ' · pending' : '');
                relay.className = reported
                    ? 'rounded-xl px-3 py-1.5 text-xs font-semibold bg-emerald-400 text-slate-950'
                    : 'rounded-xl px-3 py-1.5 text-xs font-semibold border border-white/10 text-slate-300 hover:bg-white/5';
            }

            if (flowChart && data.buckets) {
                flowChart.data.labels = data.buckets.map(b => new Date(b.t).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
                flowChart.data.datasets[0].data = data.buckets.map(b => b.flow_lpm);
                flowChart.update('none');
            }
        } catch (e) { /* keep the last values */ }
    }

    if (document.getElementById('kpi-flow')) {
        setInterval(refreshLive, 5000);
    }

    // ---- relay --------------------------------------------------------------
    const relayBtn = document.getElementById('relay-btn');
    if (relayBtn) {
        relayBtn.addEventListener('click', async () => {
            const next = relayBtn.dataset.state !== '1';
            relayBtn.disabled = true;
            try {
                const res = await fetch(relayUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ state: next })
                });
                if (res.ok) {
                    relayBtn.textContent = 'Command sent…';
                    await refreshLive();
                }
            } finally { relayBtn.disabled = false; }
        });
    }

    // ---- AI -----------------------------------------------------------------
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function renderInsight(payload, source) {
        const tone = payload.risk_level === 'critical' ? 'text-rose-300 border-rose-400/30 bg-rose-400/10'
            : payload.risk_level === 'high' ? 'text-orange-300 border-orange-400/30 bg-orange-400/10'
            : payload.risk_level === 'medium' ? 'text-amber-300 border-amber-400/30 bg-amber-400/10'
            : 'text-emerald-300 border-emerald-400/30 bg-emerald-400/10';

        const anomalies = (payload.anomalies || []).map(a => `
            <div class="rounded-lg border border-white/10 bg-slate-950/40 p-3">
                <p class="text-xs font-semibold text-slate-200">${esc(a.title)}</p>
                <p class="mt-1 text-[11px] text-slate-400">${esc(a.evidence)}</p>
                <p class="mt-1 text-[11px] text-cyan-300">${esc(a.action)}</p>
            </div>`).join('');

        const recs = (payload.recommendations || []).map(r => `<li>${esc(r)}</li>`).join('');

        document.getElementById('ai-body').innerHTML = `
            <div class="flex items-center gap-2">
                <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase ${tone}">${esc(payload.risk_level)}</span>
                <span class="text-[10px] text-slate-500">${source === 'deepseek' ? 'DeepSeek' : 'rule-based'} · confidence ${(Number(payload.confidence) * 100).toFixed(0)}%</span>
            </div>
            <p class="mt-3 text-sm font-semibold text-white">${esc(payload.headline)}</p>
            <p class="mt-2 text-xs leading-relaxed text-slate-400">${esc(payload.forecast_comment)}</p>
            ${anomalies ? `<div class="mt-3 space-y-2">${anomalies}</div>` : ''}
            ${recs ? `<div class="mt-3"><p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Recommended actions</p><ul class="mt-1 list-inside list-disc space-y-1 text-[11px] text-slate-300">${recs}</ul></div>` : ''}
            ${Number(payload.estimated_waste_rm) > 0 ? `<p class="mt-3 text-[11px] text-rose-300">Estimated waste: RM ${Number(payload.estimated_waste_rm).toFixed(2)}</p>` : ''}
        `;
    }

    const aiBtn = document.getElementById('ai-run');
    if (aiBtn) {
        aiBtn.addEventListener('click', async () => {
            aiBtn.disabled = true;
            aiBtn.textContent = 'Analysing…';
            try {
                const res = await fetch(aiUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
                });
                if (!res.ok) {
                    let msg = `Analysis failed (HTTP ${res.status}).`;
                    if (res.status === 419) msg = 'Session expired — reload the page (Ctrl+F5), sign in, then run the analysis again.';
                    if (res.status === 401 || res.status === 403) msg = 'Your session expired — sign in again.';
                    if (res.status >= 500) msg = `Analysis failed (HTTP ${res.status}). Check storage/logs/laravel.log.`;
                    throw new Error(msg);
                }
                const data = await res.json();
                renderInsight(data.payload, data.source);
            } catch (e) {
                document.getElementById('ai-body').innerHTML = `<p class="text-xs text-rose-300">${esc(e.message || 'Analysis failed.')}</p>`;
            } finally {
                aiBtn.disabled = false;
                aiBtn.textContent = 'Run analysis';
            }
        });
    }

    const chatForm = document.getElementById('chat-form');
    if (chatForm) {
        chatForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const input = document.getElementById('chat-input');
            const box = document.getElementById('chat-answer');
            const question = input.value.trim();
            if (!question) return;
            box.classList.remove('hidden');
            box.textContent = 'Thinking…';
            try {
                const res = await fetch(chatUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ question })
                });
                const data = await res.json();
                box.textContent = data.answer;
            } catch (err) {
                box.textContent = 'The assistant is unavailable right now.';
            }
        });
    }
</script>
@endpush
