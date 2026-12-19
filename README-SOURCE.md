# Smart Water Monitor — full project source

This archive is the complete source of the FYP **AI Water Monitoring** system:
Laravel web backend, Flutter Android app, ESP32-C3 MQTT firmware, bridge and
simulator.

> **Secrets are not in this zip.** `.env` files, the MQTT/Wi-Fi `config.h`, the
> SQLite database, the Android signing keystore (`key.properties` + `.jks`) and
> server logs were deliberately left out. Every one has an `.example` next to
> where it belongs.

## What is inside

```
water-monitor/                 Laravel 13 backend + MQTT bridge + firmware
├── backend/                   Laravel app (MVC, Blade web UI, Sanctum API)
│   ├── app/                   Models, controllers, AI + analytics services
│   ├── database/              Migrations and seeders (run them to create the DB)
│   ├── resources/views/       Dashboard, unit page, resident status view
│   ├── routes/                web.php (session) and api.php (Sanctum + device)
│   ├── tests/                 Feature tests (analytics, pump test, API)
│   └── public/                Entry point + vendored Tailwind/Chart.js
├── bridge/                    mqtt_bridge.py — broker → Laravel, relay commands
├── esp32-c3-mqtt-node/        Firmware for the XIAO ESP32-C3 (Arduino)
│   ├── esp32-c3-mqtt-node.ino
│   ├── config.example.h       copy to config.h and fill in credentials
│   └── README.md
├── firmware/esp32-water-node/ Earlier HTTP-only firmware variant
├── simulator/                 PHP/Python telemetry simulators (no hardware)
├── docs/                      WIRING.md, CALIBRATION.md, AI.md
├── docker/ + docker-compose.yml
└── README.md                  Main project documentation

water-monitor-android/         Flutter app (sideloaded APK)
├── lib/                       API client, screens, theme, widgets
├── test/                      Unit + golden tests (+ goldens/)
├── android/                   Gradle config, MainActivity.kt (share channel)
├── screenshots/               Rendered screens
├── pubspec.yaml / pubspec.lock
└── README-ANDROID.md

report/                        BTIS3103 final report (.docx)
```

## Quick start

### Backend (PHP 8.4, SQLite)

```bash
cd water-monitor/backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve --host=0.0.0.0 --port=8090
```

Demo accounts created by the seeder: `owner@water.test` / `password` and
`resident@water.test` / `password`. Change them before any public deployment.

For AI diagnosis set `DEEPSEEK_API_KEY` in `.env` (optional — the app falls back
to rule-based output when it is empty).

### Bridge (MQTT → API)

```bash
cd water-monitor/bridge
cp .env.example .env      # fill MQTT_PASSWORD and the device token
pip install -r ../requirements.txt
./run.sh
```

Pair a device in the web UI first; its token is shown once and goes into
`DEVICE_TOKEN` in `bridge/.env` and `config.h` in the firmware.

### Firmware (ESP32-C3)

1. Copy `esp32-c3-mqtt-node/config.example.h` → `config.h`, fill Wi-Fi, MQTT
   credentials and **your** `FLOW_PIN` / `RELAY_PIN`.
2. Arduino IDE: board **XIAO ESP32C3** (or ESP32C3 Dev Module), library
   **PubSubClient**, upload.
3. Command topic is `water_monitor/esp32_c3/pump/set` (`ON`/`OFF`).

### Android app

```bash
cd water-monitor-android
flutter pub get
flutter build apk --release
```

Release signing is read from `android/key.properties` (not included). Without
it Gradle builds an unsigned/debug-signed APK — create your own keystore and
`key.properties` to produce an installable release APK.

## How the pieces talk

```
ESP32-C3 ──MQTT──▶ broker (mqtt.nusadelta.my:1885)
                       │
                bridge/mqtt_bridge.py ──HTTP──▶ Laravel API ──▶ SQLite
                       ▲                              │
                       └── ON/OFF every 3 s ──────────┤ (device/command)
                                                      │
                          Web (Blade)  ◀───────────────┤
                          Android app  ◀───────────────┘
```

- **Online** = `devices.is_online = true` and telemetry/heartbeat within 90 s.
- **Simulation scale** `devices.sim_scale` multiplies flow/litres server-side;
  pulses stay raw. A-01-01 runs at ×1.5 so the pump's real ~5.8 L/min reads
  6–12 L/min.
- **Pump is manual only.** The single exception is the explicit *Leak test
  (demo)*: two timed phases (pump ON then pump OFF) started by a houseowner,
  which clears its own alerts when it stops.
- **Residents** see a one-screen status page (All normal / Check needed / Leak
  detected / Sensor offline) with *More details* for the full dashboard.

## Tests

```bash
cd water-monitor/backend && php artisan test        # 17 feature tests
cd water-monitor-android && flutter test            # unit + golden tests
```

## Related downloads (separate files, not in this zip)

- APK: https://water-monitor.nusadelta.my/download/
- Windows one-folder package: `water-monitor-windows.zip` (same backend wrapped
  for Windows with `.bat` launchers)

## Known gaps

- The AI is a moving-average/trend forecast plus rule-based anomaly detection,
  optionally narrated by DeepSeek — not a trained ML model.
- The ESP32-C3 firmware is the student's original sketch, unchanged except
  `PUMP_MAX_RUNTIME_MS 0` (no automatic cut-off).
- `vendor/` and generated build folders are excluded; run `composer install` /
  `flutter pub get` to restore them.
