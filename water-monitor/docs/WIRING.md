# Wiring & bench-rig assembly

## 1. Bill of materials

| Part | Notes |
|---|---|
| ESP32 DevKit (30/38 pin) | 3.3 V logic, 5 V tolerant input pin used here via divider |
| YF-S401 flow sensor | 0.3–3 L/min, ~5,880 pulses/L, 5 V supply, open-collector pulse output |
| 5 V relay module (1 channel) | opto-isolated preferred, active-LOW input |
| 12 V peristaltic pump | positive-displacement, flow roughly constant with back-pressure |
| 12 V 2 A supply | dedicated pump supply |
| 1 kΩ + 2 kΩ resistors | divider for the 5 V pulse signal |
| 1N4007 diode + 100 nF cap | flyback / snubber across the pump |
| Tank / bucket + hose + T-junction | gravity head as the "mains" |
| Needle valve or aquarium valve | leak simulator with graded openings (a cork is only on/off) |

## 2. Wiring

| Signal | ESP32 pin | Notes |
|---|---|---|
| YF-S401 VCC (red) | 5V / VIN | sensor needs 5 V |
| YF-S401 GND (black) | GND | common ground |
| YF-S401 signal (yellow) | GPIO 27 **via divider** | 5 V → 3.3 V (see below) |
| Relay VCC | 5V | |
| Relay GND | GND | |
| Relay IN | GPIO 26 | active-LOW module assumed (`RELAY_ACTIVE_LOW 1`) |
| Relay COM / NO | in series with pump +12 V | NO = pump off when unpowered |
| Status LED | GPIO 2 | onboard LED |

### 5 V → 3.3 V divider

```
sensor signal ──[1k]──┬── GPIO 27
                      │
                    [2k]
                      │
                     GND
```

5 V × 2k / (1k + 2k) = 3.33 V. Do **not** feed the 5 V pulse straight into the
ESP32 — the clamp diode will eventually fail.

### Pump side

```
+12V ──[relay COM] [relay NO]──┬── pump +
                               │
                           [1N4007]  (cathode to +12V, anode to pump −)
                               │
pump − ────────────────────────┴── 12V GND ── (optional single-point link to ESP32 GND)
```

- The pump is an inductive load: without the diode the relay contacts arc and the
  ESP32 browns out on switch-off.
- Power the pump from its own 12 V supply. Do not power it from the ESP32 5 V pin.
- If the relay module is noisy, add a 100 nF across the pump terminals.

## 3. Hydraulics — the part that decides whether the AI can see a leak

A peristaltic pump moves a **fixed volume per revolution**. With

```
pump → sensor → T ─┬── outlet
                   └── leak
```

opening the leak does **not** change the sensor reading: the pump keeps pushing
the same litres, they just take a different exit. The meter measures *how much*,
not *where it went* — a leak and a tap look identical.

Use a **constant-pressure** supply instead, and keep the sensor upstream of the T:

```
        [tank / bucket, 30–40 cm above the T]
                       │
                   YF-S401          ← total = usage + leak
                       │
                     T ─┬── pump suction → drain       (usage, relay-controlled)
                        └── needle valve → drain       (leak, gravity-fed)
```

Why this works:

- gravity gives a roughly constant head (like mains pressure);
- the pump draws a fixed *usage* flow, the leak adds an independent flow;
- the sensor sees `Q_usage + Q_leak`, so opening the valve **raises** total flow;
- with the pump OFF, the peristaltic tube seals and the only possible flow is the
  leak → the cleanest possible leak signature.

Keep the tank at least 30 cm above the T so the pump cannot starve the leak
branch, and prime both lines (no air bubbles: bubbles cause pulse jitter).

## 4. Checks before powering up

1. Pump flow into a jug — must be **≥ 0.3 L/min** for the YF-S401 to register.
2. Sensor arrow points in the flow direction.
3. Relay clicks when GPIO 26 goes LOW (active-LOW module).
4. `Serial` shows pulses when you blow through the sensor (or spin the pump).
5. Pump OFF → no flow through the usage branch (tube seals).

## 5. Safety

- Water and mains electricity: use a 12 V supply, keep the 230 V side in a proper
  enclosure, and power everything from an RCD/GFCI outlet.
- Add a drip loop and keep the ESP32 above the water line.
- Never leave a pressurised hose unattended; the tank is open, not sealed.
