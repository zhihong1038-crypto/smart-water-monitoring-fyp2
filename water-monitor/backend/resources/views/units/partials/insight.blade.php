@php
    $tone = match ($payload['risk_level'] ?? 'low') {
        'critical' => 'text-rose-300 border-rose-400/30 bg-rose-400/10',
        'high' => 'text-orange-300 border-orange-400/30 bg-orange-400/10',
        'medium' => 'text-amber-300 border-amber-400/30 bg-amber-400/10',
        default => 'text-emerald-300 border-emerald-400/30 bg-emerald-400/10',
    };
@endphp

<div class="flex items-center gap-2">
    <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase {{ $tone }}">
        {{ $payload['risk_level'] ?? 'low' }}
    </span>
    <span class="text-[10px] text-slate-500">
        {{ ($source ?? 'rules') === 'deepseek' ? 'DeepSeek' : 'rule-based' }}
        · confidence {{ number_format(($payload['confidence'] ?? 0) * 100, 0) }}%
    </span>
    @if (!empty($generated_at))
        <span class="text-[10px] text-slate-500">· {{ $generated_at->diffForHumans() }}</span>
        @if ($generated_at->lt(now()->subHour()))
            <span class="text-[10px] font-semibold text-amber-300">· stale, re-run</span>
        @endif
    @endif
</div>

<p class="mt-3 text-sm font-semibold text-white">{{ $payload['headline'] ?? '' }}</p>
<p class="mt-2 text-xs leading-relaxed text-slate-400">{{ $payload['forecast_comment'] ?? '' }}</p>

@if (! empty($payload['anomalies']))
    <div class="mt-3 space-y-2">
        @foreach ($payload['anomalies'] as $anomaly)
            <div class="rounded-lg border border-white/10 bg-slate-950/40 p-3">
                <p class="text-xs font-semibold text-slate-200">{{ $anomaly['title'] ?? 'Anomaly' }}</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ $anomaly['evidence'] ?? '' }}</p>
                <p class="mt-1 text-[11px] text-cyan-300">{{ $anomaly['action'] ?? '' }}</p>
            </div>
        @endforeach
    </div>
@endif

@if (! empty($payload['recommendations']))
    <div class="mt-3">
        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Recommended actions</p>
        <ul class="mt-1 list-inside list-disc space-y-1 text-[11px] text-slate-300">
            @foreach ($payload['recommendations'] as $recommendation)
                <li>{{ $recommendation }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (($payload['estimated_waste_rm'] ?? 0) > 0)
    <p class="mt-3 text-[11px] text-rose-300">
        Estimated waste: RM {{ number_format($payload['estimated_waste_rm'], 2) }}
    </p>
@endif
