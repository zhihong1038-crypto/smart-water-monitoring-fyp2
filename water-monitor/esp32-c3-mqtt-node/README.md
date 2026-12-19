# ESP32-C3 Water Flow Sensor & Pump Controller via MQTT

This firmware connects an **ESP32-C3** microcontroller to a **YF-S401 flow sensor** and a **1-channel relay module controlling a 12V water pump**, streaming real-time telemetry and receiving pump control commands over MQTT.

---

## 1. Hardware Pinout & Wiring

### Pin Assignment (ESP32-C3)

| Component | Component Pin | ESP32-C3 Pin | Notes |
| :--- | :--- | :--- | :--- |
| **YF-S401 Flow Sensor** | VCC (Red) | `5V / VIN` | Sensor requires 5V supply |
| | GND (Black) | `GND` | Common ground |
| | Signal (Yellow) | `GPIO 3` | **Must use voltage divider** (see below) |
| **1-Channel Relay** | VCC | `5V / VIN` | Power supply for relay coil |
| | GND | `GND` | Common ground |
| | IN (Signal) | `GPIO 7` | Active-LOW module default |
| **Status LED** | Onboard LED | `GPIO 8` | Onboard LED on ESP32-C3 SuperMini |

---

### Voltage Divider (5V Signal -> 3.3V ESP32 Pin)

The YF-S401 outputs a 5V square wave pulse. Feed it through a simple voltage divider before connecting to the ESP32-C3 3.3V pin:

```text
YF-S401 Yellow Wire (5V) ──[ 1 kΩ ]──┬── ESP32-C3 GPIO 3
                                     │
                                  [ 2 kΩ ]
                                     │
                                    GND
```
*Calculation: $5\text{V} \times \frac{2\text{k}\Omega}{1\text{k}\Omega + 2\text{k}\Omega} = 3.33\text{V}$ (Safe for ESP32-C3).*

---

### Relay & 12V Pump Circuit

```text
+12V Supply ──────────[ Relay COM ]
                      [ Relay NO  ]───────┬── Pump (+)
                                          │
                                      [ 1N4007 Diode ] (Cathode to +12V, Anode to GND)
                                          │
12V GND ──────────────────────────────────┴── Pump (−) ──── Link to ESP32 GND
```
*Tip: Place a **1N4007 flyback diode** across the pump terminals to protect against inductive voltage spikes when the relay switches off.*

---

## 2. MQTT Broker Details

- **Host:** `mqtt.nusadelta.my`
- **Port:** `1885`
- **Username:** `mqtt4student`
- **Password:** `<your MQTT password — see config.h>`

### MQTT Topics

| Topic | Direction | Payload Example / Notes |
| :--- | :--- | :--- |
| `water_monitor/esp32_c3/telemetry` | Publish | JSON payload (see below) |
| `water_monitor/esp32_c3/flow_lpm` | Publish | `1.450` (L/min) |
| `water_monitor/esp32_c3/total_liters` | Publish | `12.350` (Liters) |
| `water_monitor/esp32_c3/pump/state` | Publish | `ON` or `OFF` (Retained) |
| `water_monitor/esp32_c3/status` | Publish | `online` (Retained) / `offline` (LWT) |
| `water_monitor/esp32_c3/pump/set` | Subscribe | Send `ON`, `OFF`, `1`, `0`, or `TOGGLE` |

### JSON Telemetry Payload Format
```json
{
  "flow_lpm": 1.450,
  "flow_mls": 24.17,
  "interval_liters": 0.0483,
  "total_liters": 12.350,
  "pulses": 72618,
  "pump": "ON",
  "rssi": -65,
  "uptime_s": 542
}
```

---

## 3. Arduino IDE Setup Instructions

1. **Install ESP32 Board Package**:
   - In Arduino IDE, go to `File` -> `Preferences`.
   - Add to *Additional Boards Manager URLs*:
     `https://raw.githubusercontent.com/espressif/arduino-esp32/gh-pages/package_esp32_index.json`
   - Go to `Tools` -> `Board` -> `Boards Manager`, search for `esp32` by Espressif and install it.

2. **Install Required Libraries**:
   - Go to `Sketch` -> `Include Library` -> `Manage Libraries...`
   - Search for **PubSubClient** (by Nick O'Leary) and click **Install**.

3. **Configure Board Settings**:
   - `Tools` -> `Board` -> `esp32` -> **ESP32C3 Dev Module**
   - `Tools` -> `USB CDC On Boot` -> **Enabled** (Required for Serial output over USB-C)
   - `Tools` -> `Flash Size` -> **4MB**
   - Select your COM port.

4. **Edit Wi-Fi Credentials**:
   - Open [config.h](config.h).
   - Update `WIFI_SSID` and `WIFI_PASSWORD` with your 2.4GHz Wi-Fi details.

5. **Upload & Test**:
   - Click **Upload**.
   - Open Serial Monitor at **115200 baud**.

---

## 4. Test & Monitor from PC

A Python script is included in `water-monitor-windows/scripts/mqtt_water_monitor.py`.

Run it to monitor the ESP32-C3 live data or remotely toggle the pump:

```powershell
# 1. Install paho-mqtt if not already installed
pip install paho-mqtt

# 2. Start live monitor (listen for flow data)
python water-monitor-windows\scripts\mqtt_water_monitor.py

# 3. Or send a single command to turn pump ON / OFF:
python water-monitor-windows\scripts\mqtt_water_monitor.py --pump on
python water-monitor-windows\scripts\mqtt_water_monitor.py --pump off
```
