# MQTT → Laravel bridge

Bridges the ESP32's MQTT topics into the web dashboard, so the board appears
online and its flow/volume reaches the same database the Android app uses.

```
ESP32 ── MQTT ──▶ mqtt.nusadelta.my:1885
                        │
                   mqtt_bridge.py
                        │ HTTP + device token
                        ▼
              Laravel /api/v1/telemetry + /heartbeat
```

## Setup

```bash
cd bridge
python3 -m pip install -r requirements.txt
cp .env.example .env
# fill MQTT_PASSWORD and DEVICE_TOKEN (from: php artisan water:pair-mqtt)
./run.sh
```

Keep it running:

```bash
nohup ./run.sh > bridge.log 2>&1 &
```

## Mapping

| Topic | Action |
|---|---|
| `<base>/status` = `online` | `POST /api/v1/heartbeat` → device online |
| `<base>/pump/state` = `ON/OFF` | heartbeat with `relay_state` |
| `<base>/telemetry` JSON | `POST /api/v1/telemetry` every 5 s |
| web relay toggle | bridge publishes `<base>/set/pump` = `ON/OFF` |

Telemetry fields: `flow_lpm`, `total_liters` (delta is computed), `pulses`,
`pump`, `rssi`. The server applies the device's `sim_scale` (×6), so a
1.5 L/min pump reads as 9 L/min.

If the firmware expects different pump payloads, change `PUMP_ON_PAYLOAD` /
`PUMP_OFF_PAYLOAD` in `.env`.
