# Flow-sensor calibration (YF-S401)

Stock value: **5,880 pulses per litre** (datasheet typical, ±10%). Calibrate your
actual sensor + pump combination, because tubing, voltage and sensor tolerance
shift it.

## Procedure

1. Fill a container with a known volume (e.g. 2 L) and prime the line.
2. Start the pump and collect water for **60 s** into a measuring jug.
3. Note the total pulses from the serial log (add a temporary print of
   `pulseCount`), or compute from the firmware's reported litres.
4. `pulses_per_litre = total_pulses / measured_litres`
5. Repeat 3× and take the mean. Accept if the spread is < 3%.

Example: 1.02 L in 60 s with 6,010 pulses → 5,892 pulses/L.

## Where to put the value

| Place | Why |
|---|---|
| `PULSES_PER_LITRE` in `esp32-water-node.ino` | the device is the source of truth for litres |
| `devices.pulses_per_litre` (dashboard / DB) | documentation + server-side checks |

They must match, otherwise the rollups and the AI baseline use a different scale
than the firmware.

## Sanity checks

- `flow_lpm ≈ pulses_per_second / pulses_per_litre × 60`
- At 0.45 L/min you should see ≈ 44 pulses/s with the stock value.
- Sensor range is 0.3–3 L/min. If your peristaltic pump delivers ~100 mL/min
  (0.1 L/min), it is **below the sensor's floor** — use a larger pump or a
  different sensor, otherwise every downstream number is noise.



## Simulation scale (bench rig only)

The rig is a scale model. The YF-S401 measures 0.3–3 L/min, while a shower is
6–12 L/min and a person uses 150–250 L/day. Set a per-device `sim_scale` so the
scaled flow matches the fixture being emulated:

```
k = target fixture flow / measured rig flow
example: 9 L/min shower / 1.5 L/min pump = 6
```

- The API multiplies `litres` and `flow_lpm` by `k` on ingest.
- `pulses` stay raw; `telemetry.meta` stores `raw_litres`, `raw_flow_lpm`, `sim_scale`.
- The web pairing form defaults to **×6**; use **×1** for a real meter.
- Changing the scale only affects **new** telemetry; re-pair or reset history if
  you need a consistent series.

Leak caveat: a 0.45 L/min cork leak ×6 reads as 2.7 L/min — a running tap, not a
drip. A real drip is below the YF-S401's 0.3 L/min floor and cannot be measured
by this sensor.

## Unit tests

`backend/tests/Feature/WaterAnalyticsTest.php` checks the forecast arithmetic and
the detector thresholds against fixed fixtures, so calibration changes cannot
silently break the alert logic.
