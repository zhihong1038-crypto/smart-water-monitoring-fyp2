# Smart Water — Android app

Signed release APK for the Laravel backend. No Google Play, no Play Console,
no Google services — sideload it.

| | |
|---|---|
| Package | `com.aquasense.water_monitor` |
| Version | 1.0.10 (11) |
| APK | `app-release.apk` (56 MB, universal) |
| Min Android | 7.0 (API 24) |
| Target | Android 16 (API 36) |
| Signing | `android/app/water-release.jks` (CN=Smart Water Monitor) |
| APK download | **http://192.168.68.57:9000/app-release.apk** |
| Source zip | **http://192.168.68.57:9000/water-monitor-android.zip** |

## Screenshots

Rendered from the real widgets in the test harness (390 × 844 @3x):

| | |
|---|---|
| `screenshots/connect.png` | server setup |
| `screenshots/login.png` | sign in |
| `screenshots/overview.png` | portfolio, budget, unit cards |
| `screenshots/unit.png` | live gauge, relay, forecast, AI |
| `screenshots/alerts.png` | alert rail + acknowledge |
| `screenshots/assistant.png` | DeepSeek chat |
| `screenshots/settings.png` | thresholds + account |

## Install

1. Copy `app-release.apk` to the phone (USB, or open the download URL on the
   phone while on the same Wi-Fi).
2. Tap the file → allow "Install unknown apps" for your browser/file manager.
3. Open **Smart Water**.

Cloud: any internet connection. LAN mode: same Wi-Fi as the PC.

## First run

1. The default is the cloud server:
   **`https://water-monitor.nusadeltamqtt.online`** (valid TLS certificate).
   Tap **Test** → **Continue**.
   LAN alternatives: `http://192.168.68.57:8090` (this Linux box) or
   `http://192.168.68.52:8090` (Windows PC).
2. The field also accepts a pasted web URL (`.../login`) and strips the path.
3. Sign in:

   | Role | Email | Password |
   |---|---|---|
   | Houseowner | `owner@water.test` | `password` |
   | Resident | `resident@water.test` | `password` |

The URL is saved; change it in **Settings → Connection → Change** (that signs
you out and returns to the connect screen).

> The cloud backend already exposes all routes (verified: login, dashboard,
> units, alerts, acknowledge, settings, AI with DeepSeek). For LAN mode the
> Windows backend needs the updated `water-monitor-windows.zip`; otherwise
> acknowledging alerts or saving thresholds returns "Not found".

## What is in the app

| Screen | Function |
|---|---|
| Overview | Today's volume, **estimated bill + month-end projection**, live flow, budget bar, every unit |
| Unit detail | Live gauge, relay switch, today/MTD/projection/**est. bill**, 24 h chart, 30-day bars, forecast, AI diagnosis, alerts |
| Alerts | Active/all filter, unit, evidence, estimated cost, acknowledge |
| Assistant | DeepSeek chat scoped to a unit, suggested questions |
| Settings | Account, server, limits/warning/leak threshold/night window, auto-shutoff, AI toggle, sign out |

**1.0.10 fix.** 1.0.9 added the `share_plus` plugin and the app could no longer
sign in on the student's phone (`jni_flutter` / 24 dependency bumps). Removed
the plugin entirely; the CSV export now uses a small `MethodChannel`
(`com.aquasense.water_monitor/share` → `shareCsv`) in `MainActivity.kt` with a
`FileProvider`, and the app is back on the known-good 1.0.8 dependency set.
Sign-in also retries the official server once when a saved LAN/custom address
fails, and the login screen shows `Server · <host>`.

**Export CSV + leak test in the app (1.0.9).** The unit screen's header has a
download icon that pulls `GET /api/v1/units/{id}/export` and opens the Android
share sheet with the CSV (via `share_plus`). Houseowners also get the
**Leak test (demo)** card on the unit screen: 1/3/5/10 min per phase, live
countdown, normal → leak phase and Stop; it calls `POST /units/{id}/test` and
`DELETE /units/{id}/test`, and the state comes from the unit payload's `test`
field.

**Simple resident screen (1.0.8).** A resident with one unit lands on a single
status panel — *All normal*, *Check needed*, *Leak detected* or *Sensor
offline* — with today's litres, the monthly budget and one **More details**
button that opens the full dashboard. The rule matches the web: a leak only
wins when it is current, or when the node is online and still reporting it.

**Server address (1.0.7).** The default server is now
`https://water-monitor.nusadelta.my`. A saved address pointing at the expired
`water-monitor.nusadeltamqtt.online` host is replaced with the new default on
launch, so updating the APK is enough — no Settings edit needed. A LAN address
you set yourself is left alone.

**Download.** https://water-monitor.nusadelta.my/download/ (direct APK:
`.../download/app-release.apk`).

**Resident names.** A houseowner can edit every resident from **Settings →
Residents → Edit** (and on the web from the unit page's **Residents** card).
Every user can edit their own name/phone from **Settings → Edit**. The email and
login stay the same; only the display name changes.

**AI + stale insights.** The web AI error now shows the real reason (session
expired / HTTP status), and stored diagnoses show how old they are (`stale,
re-run` after an hour). The app's AI request timeout is 75 s (the server allows
45 s for DeepSeek), so a slow model no longer shows "analysis failed".

**Device identity + pump honesty.** The unit detail shows the actual device
serial (`esp32_c3`), not the unit code, and `SIM ×N` when a bench scale factor is
set. The relay switch reflects the **reported** pump state; if the command has
been sent but the device hasn't confirmed it, the subtitle changes to
"Command sent — waiting for the device" and the web button appends `· pending`.

**Bill.** Estimated as `month-to-date litres × tariff`. The overview shows the
bill so far and the projected month-end bill; every unit card shows its own bill,
and the unit detail has an `Est. bill` tile. The tariff comes from
`water.tariff_per_m3` (RM 2.16/m³) when the backend returns it; otherwise the app
falls back to 2.16. It is an estimate, not the utility invoice — Malaysian
domestic bills are tiered, and this project uses the flat rate from the report.

**History.** This shows the current month plus a projection. A separate
monthly-bill history screen would need a new `GET /bills` aggregation endpoint.

The AI card calls `POST /api/v1/units/{id}/ai/analyze` and renders the strict
JSON payload (risk, headline, anomalies, recommendations, waste). The assistant
calls `/ai/chat`. If DeepSeek is unkeyed or offline, the backend falls back to
rules and the app labels it "rule-based".

## Design

One direction: **night-shift building services console**. Ink surfaces, aqua for
live/normal, amber for warning, rose for critical; Inter for UI and JetBrains
Mono for every number, so digits align in columns. No gradients on cards, no
glass, no decorative icons. Charts and the gauge are hand-painted
(`CustomPainter`) so there is no chart dependency and they match the tokens.
Material 3 navigation, 48 dp targets, edge-to-edge with safe areas, dark-first,
loading/empty/error/stale states on every data screen.

## Build it yourself

Requirements: Docker (the image contains Flutter 3.44 + Android SDK 36).

```bash
cd water-monitor-android
docker run --rm --platform linux/amd64 --security-opt seccomp=unconfined \
  -v "$PWD":/app \
  -v /tmp/opencode/flutter-cache/pub:/root/.pub-cache \
  -v /tmp/opencode/flutter-cache/gradle:/root/.gradle \
  -w /app ghcr.io/cirruslabs/flutter:stable \
  sh -c "flutter pub get && flutter build apk --release"
```

Output: `build/app/outputs/flutter-apk/app-release.apk`.

On a normal machine with Flutter installed: `flutter build apk --release`.

Checks before shipping:

```bash
flutter analyze     # 0 issues
flutter test        # 9 tests (formatting, URL normalisation, rendered screens)
```

### Signing

`android/key.properties` + `android/app/water-release.jks` — keep them private
and back them up; every future APK must use the same key to upgrade in place.
Passwords are in `key.properties` (demo build: `watermonitor`). They are
git-ignored.

Bump `version: 1.0.1+2` in `pubspec.yaml` before the next build.

The **source zip includes the keystore and `key.properties`** so the project can
be rebuilt with the same signature. Treat that zip as private.

Golden screenshots live in `test/goldens/`; refresh them after an intentional UI
change with:

```bash
flutter test --update-goldens test/golden_test.dart test/golden_screens_test.dart
```

## Backend endpoints used

```
POST /api/v1/auth/login
GET  /api/v1/dashboard
GET  /api/v1/units/{id}            (+ daily[30], insight)
POST /api/v1/units/{id}/relay
PUT  /api/v1/units/{id}/settings   (new)
POST /api/v1/units/{id}/ai/analyze
POST /api/v1/units/{id}/ai/chat
GET  /api/v1/alerts                (new)
POST /api/v1/alerts/{id}/acknowledge (new)
```

## Known limits (v1)

- **Relay control depends on the firmware.** The MQTT bridge publishes
  `set/pump` and `set/relay1` (`on/off/1/0/ON/OFF` tested); the current board
  firmware ignores them, so the app/web stay in `pending` until the firmware
  handles the command. Telemetry and online status work regardless.
- **No push notifications.** The app polls every 5 s while a unit screen is open
  and every 20 s on the overview. Closed-app leak alerts need FCM + a Laravel
  sender (next step); iOS would need APNs.
- **Cleartext HTTP** on the LAN (`usesCleartextTraffic="true"`). Fine for the
  demo; a public deployment needs HTTPS.
- Token is stored in `shared_preferences` (not the Android Keystore). Acceptable
  for a LAN demo; use `flutter_secure_storage` before shipping publicly.
- No in-app CSV export yet (the API endpoint exists); no iOS build.
- Verified by `flutter analyze`, unit tests and a rendered golden screenshot.
  **Not yet run on physical hardware** — touch feel, keyboard insets and the
  relay round-trip must be checked on the phone.
