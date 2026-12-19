# Smart Water Monitor — IoT + AI water consumption platform

Final Year Project implementation: **ESP32 + YF-S401 flow sensor + relay/pump** →
**Laravel 13 (MVC) + MySQL/SQLite** → **web dashboard + mobile-ready REST API**, with a
**DeepSeek-powered AI layer** that forecasts the month-end bill, detects leaks and
explains what to do.

> Report reference: `../BTIS3103_2026B_B240149B (1).docx`
> (Ch. 1 objectives, Ch. 4 use cases, Ch. 5 prototypes, Ch. 6 limitations).

---

## 1. What is implemented

| Report requirement | Where |
|---|---|
| Real-time flow monitoring, per-node serial number | `firmware/`, `POST /api/v1/telemetry`, live dashboard |
| Monthly limit + early warning (75%) | `sub_units` settings, `AnomalyDetector::evaluateBudget` |
| Downloadable usage report | `GET /units/{unit}/export` (CSV) |
| AI prediction of daily average and month-end | `WaterAnalytics::forecast` (WMA + OLS trend) |
| AI leak / anomaly alerts | `AnomalyDetector` (continuous flow, night flow, relay/flow contradiction, p95 spike) |
| AI diagnosis + recommendations | `WaterAnalyst` → DeepSeek `deepseek-chat` |
| Assistant ("why is my bill high?") | `WaterAssistant` |
| Acknowledge anomaly alert (UC10) | `POST /alerts/{alert}/acknowledge` |
| Register IoT sensor node (UC8) | Device pairing UI → one-time token |
| Auto-shutoff on confirmed leak | Relay command via `devices.desired_relay_state` |
| Houseowner / resident roles | `users.role`, scoped queries |

**Not built yet:** Flutter client (the REST API is ready), PDF export (CSV works),
MQTT broker, queued/scheduled analysis (currently runs opportunistically on ingest).

---

## 2. Architecture

```
 ┌────────────── bench rig ──────────────┐        ┌──────────── Laravel 13 ────────────┐
 │  reservoir (gravity head)             │        │  POST /api/v1/telemetry            │
 │        │                              │  Wi-Fi │    ├─ validate + insert           │
 │     YF-S401 ── pulses ──► ESP32 ──────┼───────►│    ├─ refresh daily rollup        │
 │        │                    │         │  HTTPS │    └─ AnomalyDetector.evaluate()   │
 │        T ── pump (usage)    └─ relay ─┘        │                                    │
 │        └── valve (leak)                        │  WaterAnalytics (numbers)          │
 └───────────────────────────────────────┘        │  WaterAnalyst  (DeepSeek text)      │
                                                  │  MySQL / SQLite                    │
                                                  └───────────────┬────────────────────┘
                                                                  │ Blade dashboard
                                                                  │ Sanctum REST API
                                                            houseowner / resident
```

Design rule: **PHP computes every number; DeepSeek only interprets them.** The
forecast, leak rate and z-scores are deterministic and testable, the LLM cannot
invent readings, and the app keeps working with no API key (rule-based fallback).

---

## 3. Quick start (this machine)

The host is a 32-bit userland, so PHP runs in a pinned amd64 container.

```bash
cd "AI Water Monitoring/water-monitor"

# first time only (database + demo data)
./scripts/artisan.sh migrate:fresh --seed

# start the server
./scripts/dev.sh
# → http://localhost:8090
```

Demo accounts:

| Role | Email | Password |
|---|---|---|
| Houseowner | `owner@water.test` | `password` |
| Resident | `resident@water.test` | `password` |

Demo device tokens (already paired, for the firmware/simulator):

| Serial | Token |
|---|---|
| `WTR-ESP32-0001` | `wtr_demo_device_0001` |
| `WTR-ESP32-0002` | `wtr_demo_device_0002` |
| `WTR-ESP32-0003` | `wtr_demo_device_0003` |

```bash
# artisan inside the container
./scripts/artisan.sh tinker
./scripts/artisan.sh route:list
```

### With a normal amd64 host / MySQL

`docker compose up -d` builds `docker/php/Dockerfile` (PHP 8.4 + pdo_mysql) and a
MySQL 8 container. Point `backend/.env` at `db:3306` and run
`docker compose exec app php artisan migrate --seed`.

---

## 4. AI layer

### 4.1 Numbers (deterministic, PHP)

- **Forecast** (`WaterAnalytics::forecast`): 14-day weighted moving average plus a
  7-day OLS slope, projected over the remaining days of the month.
  Outputs month-end litres, projected %, days-to-limit, confidence.
- **Leak detection** (`AnomalyDetector`):
  1. continuous flow ≥ `leak_threshold_lpm` for `continuous_flow_minutes`
  2. any flow while the relay is OFF (bypass / stuck valve)
  3. spike above 2.5 × the learned p95 of the last 7 days
  4. relay ON but no pulses (dry run / air lock)
  5. flow inside the configured night window
  6. budget at warning % and at 100%
  - 30-minute cooldown per alert type, auto-shutoff on critical leaks.
- **Cost estimate**: litres × RM/m³ tariff (default RM 2.16/m³, Johor domestic tier).

### 4.2 Language (DeepSeek)

```
DEEPSEEK_API_KEY=sk-...
DEEPSEEK_BASE_URL=https://api.deepseek.com
DEEPSEEK_MODEL=deepseek-chat
```

- `WaterAnalyst` sends a compact JSON snapshot (14 daily totals, forecast, baseline,
  current flow, recent alerts) and requests strict JSON:
  `headline, risk_level, forecast_comment, anomalies[], recommendations[],
  estimated_waste_rm, confidence`.
- `WaterAssistant` answers free-text questions over the same snapshot.
- Every call is logged in `ai_insights` (tokens + payload) for the report's
  cost/usage section.
- **No key?** Both services fall back to a rule-based diagnosis, so the demo still
  runs. The UI labels the source (`DeepSeek` vs `rule-based`).

---

## 5. Bench rig

⚠️ **Sensor placement matters.** A peristaltic pump is a constant-*flow* source:
put it *before* the sensor and opening the leak only diverts water, so total flow
never changes. Use a gravity head as the "mains", keep the pump on the usage
branch, and keep the sensor upstream of the T — see `docs/WIRING.md`.

```
[tank ~30-40 cm above the T]
          │
      YF-S401            ← total = usage + leak
          │
        T ─┬── pump (usage, relay-controlled)
           └── valve/cork (leak, gravity-fed)
```

Wiring, power and safety: `docs/WIRING.md`
MQTT bridge (ESP32 publishes `water_monitor/esp32_c3/#`): `bridge/README.md`
Pulse calibration + simulation scale: `docs/CALIBRATION.md`

The bench is a scale model, so each device has a `sim_scale` factor. The pair
form defaults to **×6**: a 1.5 L/min pump reads as ~9 L/min, inside the normal
6–12 L/min fixture range. Litres/flow are scaled on ingest; pulses stay raw and
the raw values are kept in `telemetry.meta`. Use ×1 for a real meter.
AI method details: `docs/AI.md`

---

## 6. Firmware

Two firmware variants:

| Sketch | Transport | Pump control |
|---|---|---|
| `firmware/esp32-water-node` | HTTP to the Laravel API | `/device/command` poll |
| **`firmware/esp32-c3-mqtt`** | **MQTT (current board)** | **`set/pump` + `set/relay1`** |

The board currently publishes `water_monitor/esp32_c3/#`; use the MQTT sketch.
It has a real `set/pump` handler, LWT `status`, retained `pump/state`, unique
client ID, and the same telemetry JSON the bridge expects. See
`firmware/esp32-c3-mqtt/README.md` — set `FLOW_PIN` / `RELAY_PIN` to match the
actual wiring before flashing.


```bash
cp firmware/esp32-water-node/config.example.h firmware/esp32-water-node/config.h
# edit Wi-Fi, API_BASE_URL (LAN IP of this machine) and DEVICE_TOKEN
```

Open `firmware/esp32-water-node/esp32-water-node.ino` in Arduino IDE (ESP32 core),
board **ESP32 Dev Module**, upload at 115200.

Firmware behaviour:

- 1-second pulse aggregation, 5-second telemetry batches
- offline ring buffer (24 readings ≈ 2 min), retried on reconnect
- polls `/device/command` every 10 s for relay state
- **failsafe:** relay forced OFF after 10 min without server contact
- NTP timestamps (UTC ISO-8601)

## 7. Simulator (no hardware)

**Requirements:** Python 3.8+ only. No pip packages — `simulate.py` imports
nothing outside the standard library, so `python -m pip install -r requirements.txt`
is a deliberate no-op. On Windows use `simulate.bat` (runs the PHP simulator,
no Python needed).

```bash
python3 simulator/simulate.py --scenario mixed --leak-rate 0.4
```

Scenarios: `normal`, `leak`, `burst`, `mixed`, `idle`.
The simulator honours relay commands, so auto-shutoff is observable end-to-end.

### 5-minute demo script

1. `./scripts/dev.sh`, open the dashboard as `owner@water.test`.
2. Start `simulate.py --scenario mixed` → live flow, history chart, forecast update.
3. Unit `A-01-01` already has a seeded leak; open it and press **Run analysis**
   → risk `critical`, anomaly + recommendation (or DeepSeek if a key is set).
4. Press **Pump OFF** → relay command is queued; the simulator stops the pump.
5. Run `simulate.py --scenario leak` → flow with relay OFF → new
   `continuous_leak` alert + auto-shutoff.
6. Acknowledge the alert, export the CSV, show the AI assistant.

---

## 8. API

Device (per-device bearer token):

```
POST /api/v1/telemetry        batch ingest (max 300 readings)
GET  /api/v1/device/command   relay command + calibration
```

User (Sanctum bearer token from `POST /api/v1/auth/login`):

```
GET  /api/v1/dashboard
GET  /api/v1/units/{id}
POST /api/v1/units/{id}/relay          {"state": true|false}
POST /api/v1/units/{id}/ai/analyze
POST /api/v1/units/{id}/ai/chat        {"question": "..."}
POST /api/v1/units/{id}/evaluate       run the detector now
```

Ingest example:

```bash
curl -X POST http://localhost:8090/api/v1/telemetry \
  -H "Authorization: Bearer wtr_demo_device_0001" \
  -H "Content-Type: application/json" \
  -d '{"firmware_version":"1.0.0","readings":[
        {"pulses":100,"litres":0.017,"flow_lpm":0.45,"relay_state":false,"rssi":-61}]}'
```

## 9. Data model

`users` (role, houseowner_id) → `sub_units` (limit, thresholds, night window) →
`devices` (serial, token hash, calibration, relay state) → `telemetry`
(5 s rows) → `daily_rollups` (per-day aggregates) → `alerts` → `ai_insights`.

## 10. Evaluation plan (for the report)

Because the rig is scriptable, every episode is labelled by construction:

| Leak size (valve) | Flow regime | Repetitions | Metrics |
|---|---|---|---|
| closed, drip, 25%, 50%, burst | idle / normal / shower | 10–20 each | detection latency, precision/recall/F1, false alarms/day, leak-rate MAE |

Compare `rule-only` vs `rules + p95 baseline` vs `DeepSeek narrative` for
usefulness (not accuracy). Forecast accuracy: MAPE over held-out days.
