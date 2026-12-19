# AI design notes

The report promises "AI-based prediction" and "predictive moving average"
(§1.4, §2.5.3). This implementation splits the work so the thesis can defend both
the maths and the language layer.

## 1. Deterministic layer (PHP)

### Forecast — weighted moving average + trend

For daily totals `x₁…xₙ` (n = 30, most recent last):

```
WMA = Σ wᵢ·xᵢ / Σ wᵢ ,  wᵢ = 1…14 for the last 14 days
slope = OLS(x, y) over the last 7 days
daily_projection = max(0, WMA + 0.5 · slope · 7)
projected_month_end = month_to_date + daily_projection · days_remaining
```

Outputs: `projected_month_end_litres`, `percent_used`, `projected_percent`,
`days_to_limit`, `will_exceed`, `confidence` (low/medium/high by days observed).
This is exactly the report's Objective 3 and is unit-testable.

### Anomaly detection — rules + learned threshold

| Rule | Trigger | Type |
|---|---|---|
| Continuous flow | flow ≥ `leak_threshold_lpm` for `continuous_flow_minutes` | `continuous_leak` (critical) |
| Flow while relay OFF | any sustained flow with the pump closed | `continuous_leak` / `high_flow` (critical) |
| Spike | peak > 2.5 × p95 of the last 7 days and > 4 × threshold | `high_flow` (warning) |
| Dry run | relay ON, no pulses for the window | `sensor_fault` (warning) |
| Night flow | flow inside `night_start–night_end` | `continuous_leak` (warning) |
| Budget | ≥ warning % / ≥ 100 % | `budget_warning` / `budget_exceeded` |
| Offline | no telemetry for 3 min | `device_offline` (info) |

`p95` is the learned part: it adapts to the calibrated pump instead of a
hard-coded litre value. Alerts have a 30-minute cooldown per type; critical leaks
can force `desired_relay_state = false` (auto-shutoff), which the firmware
executes on its next poll.

### Why not deep learning

A single flow sensor produces one scalar per second. There is no spatial or
spectral structure for a CNN/LSTM to exploit, and a bench rig cannot supply the
hundreds of thousands of labelled cycles a deep model needs. A transparent
statistical baseline plus rules is both more accurate here and defensible in a
viva. If the report needs an "ML" section, the p95 baseline + threshold tuning on
labelled episodes is the honest framing.

## 2. Language layer (DeepSeek)

- Endpoint: `POST {DEEPSEEK_BASE_URL}/chat/completions`
- Model: `deepseek-chat`, `temperature 0.2`, `response_format: json_object`
- The prompt receives **only** computed data: 14 daily totals, forecast object,
  baseline p95, current flow, relay state, 5 recent alerts, tariff.
- Strict output schema:

```json
{
  "headline": "≤16 words",
  "risk_level": "low|medium|high|critical",
  "forecast_comment": "≤45 words",
  "anomalies": [{"title": "", "evidence": "", "action": ""}],
  "recommendations": ["≤4 imperatives"],
  "estimated_waste_rm": 0.0,
  "confidence": 0.0
}
```

- Guardrails: the system prompt forbids inventing readings; the response is
  normalised and any missing key falls back to the rule-based value.
- Failures (401, timeout, invalid JSON) are caught and logged; the UI shows the
  rule-based diagnosis with a label, so a demo never dies from a dead API key.
- Every call is stored in `ai_insights` with token counts for a cost table.

## 3. Assistant

`WaterAssistant` answers free text with the same snapshot. It is deliberately
read-only: it cannot actuate the relay. Actions stay in the deterministic layer.

## 4. Evaluation

Since the rig is controllable, ground truth is known:

- Label every episode (valve opening × pump state × repetition).
- Report detection latency, precision/recall/F1, false alarms per simulated day,
  and leak-rate MAE (`measured − expected pump flow`).
- Forecast: MAPE over held-out days, and whether the "will exceed" flag fires
  before 75 % of budget.
- Ablation: rule-only vs rule+p95 vs rule+p95+DeepSeek (usefulness scored by a
  short rubric, not accuracy).

## 5. Limitations to state honestly

- Single-sensor disaggregation cannot identify *which* fixture leaked; the
  "activity inference" in §5.3.10 is limited to the profiles that were scripted.
- p95 adapts slowly; a leak that starts during the learning window becomes the
  new normal (mitigate by resetting the baseline after maintenance).
- The LLM explains but does not measure; its confidence field is a language
  estimate, not a statistical interval.
