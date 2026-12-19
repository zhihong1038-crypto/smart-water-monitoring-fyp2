#!/usr/bin/env python3
"""MQTT -> Laravel bridge for the Smart Water Monitor bench rig.

Subscribes to the ESP32's MQTT topics, maps telemetry into the Laravel API,
sends heartbeats for status, and forwards web relay commands back to the board.

Topics expected (base = water_monitor/esp32_c3):
  status        online | offline
  telemetry     {"flow_lpm":..,"interval_liters":..,"total_liters":..,"pulses":..,"pump":"OFF","rssi":..}
  pump/state    ON | OFF
  set/pump      ON | OFF      (bridge publishes)
  pump/set      ON | OFF      (bridge also publishes: topic the
                               esp32-c3-mqtt-node sketch subscribes to)
"""

import json
import os
import sys
import threading
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone

import paho.mqtt.client as mqtt

MQTT_HOST = os.environ.get("MQTT_HOST", "mqtt.nusadelta.my")
MQTT_PORT = int(os.environ.get("MQTT_PORT", "1885"))
MQTT_USERNAME = os.environ.get("MQTT_USERNAME", "")
MQTT_PASSWORD = os.environ.get("MQTT_PASSWORD", "")
MQTT_BASE = os.environ.get("MQTT_BASE", "water_monitor/esp32_c3").rstrip("/")

API_URL = os.environ.get("API_URL", "http://127.0.0.1:8090/api/v1").rstrip("/")
DEVICE_TOKEN = os.environ.get("DEVICE_TOKEN", "")
PUBLISH_INTERVAL = float(os.environ.get("PUBLISH_INTERVAL", "5"))
# esp32-c3-mqtt-node listens on <base>/pump/set; the web docs use <base>/set/pump.
# Publish to every variant so either firmware responds.
PUMP_SET_TOPICS = [
    f"{MQTT_BASE}/pump/set",
    f"{MQTT_BASE}/set/pump",
    f"{MQTT_BASE}/set/relay1",
]
PUMP_ON = os.environ.get("PUMP_ON_PAYLOAD", "ON")
PUMP_OFF = os.environ.get("PUMP_OFF_PAYLOAD", "OFF")
FIRMWARE = os.environ.get("FIRMWARE_VERSION", "mqtt-1.0")

if not DEVICE_TOKEN:
    print("DEVICE_TOKEN is missing", flush=True)
    sys.exit(1)

lock = threading.Lock()
latest = None
last_total = None
last_post = 0.0
http_failures = 0
command_started = False
board_online = False
force_sync = False


def log(message: str) -> None:
    print(f"[{datetime.now().strftime('%H:%M:%S')}] {message}", flush=True)


def api(method: str, path: str, payload=None):
    global http_failures
    data = json.dumps(payload).encode() if payload is not None else None
    request = urllib.request.Request(API_URL + path, data=data, method=method)
    request.add_header("Authorization", "Bearer " + DEVICE_TOKEN)
    request.add_header("Accept", "application/json")
    if data is not None:
        request.add_header("Content-Type", "application/json")

    try:
        with urllib.request.urlopen(request, timeout=8) as response:
            body = response.read().decode()
            http_failures = 0
            return json.loads(body) if body else {}
    except urllib.error.HTTPError as exc:
        if http_failures < 3:
            log(f"API {method} {path} -> HTTP {exc.code}: {exc.read().decode()[:200]}")
        http_failures += 1
    except Exception as exc:  # network/timeout
        if http_failures < 3:
            log(f"API {method} {path} failed: {exc}")
        http_failures += 1
    return None


def heartbeat(relay=None, online=None) -> None:
    payload = {"firmware_version": FIRMWARE}
    if relay is not None:
        payload["relay_state"] = bool(relay)
    if online is not None:
        payload["online"] = bool(online)
    api("POST", "/heartbeat", payload)


def post_reading(data: dict) -> None:
    global last_total, last_post

    now = time.time()
    if now - last_post < PUBLISH_INTERVAL:
        return

    total = float(data.get("total_liters") or 0)
    if last_total is None or total < last_total:
        litres = float(data.get("interval_liters") or 0)
    else:
        litres = max(0.0, total - last_total)
    last_total = total

    flow = float(data.get("flow_lpm") or 0)
    pulses = int(data.get("pulses") or 0)
    pump = str(data.get("pump") or "").upper()
    relay = pump in ("ON", "1", "TRUE", "OPEN")
    rssi = data.get("rssi")

    reading = {
        "recorded_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "pulses": pulses,
        "litres": round(litres, 4),
        "flow_lpm": round(flow, 3),
        "relay_state": relay,
        "source": "mqtt",
    }
    if isinstance(rssi, (int, float)):
        reading["rssi"] = int(rssi)

    result = api("POST", "/telemetry", {"firmware_version": FIRMWARE, "readings": [reading]})
    if result is not None:
        last_post = now
        log(f"telemetry {flow:.2f} L/min +{litres:.3f} L relay={'ON' if relay else 'OFF'}")


def on_connect(client, userdata, flags, reason_code, properties=None):
    log(f"connected {MQTT_HOST}:{MQTT_PORT} rc={reason_code}")
    client.subscribe(f"{MQTT_BASE}/#", qos=0)
    # Wait for the retained status topic; do not fake "online" on connect.
    start_commands(client)


def on_disconnect(client, userdata, flags, reason_code, properties=None):
    log(f"disconnected rc={reason_code}; reconnecting")


def on_message(client, userdata, message):
    global board_online, force_sync
    suffix = message.topic[len(MQTT_BASE):].lstrip("/")
    payload = message.payload.decode(errors="replace").strip()

    if suffix == "status":
        board_online = payload.lower() == "online"
        if board_online:
            # Re-apply the web's desired relay state after a reconnect.
            force_sync = True
        heartbeat(online=board_online)
        log(f"status {payload} -> device {'online' if board_online else 'offline'}")
        return

    if suffix == "pump/state":
        state = payload.upper() in ("ON", "1", "TRUE", "OPEN")
        heartbeat(state, online=board_online)
        log(f"pump state {payload}")
        return

    if suffix == "telemetry":
        try:
            data = json.loads(payload)
        except json.JSONDecodeError:
            log(f"bad telemetry JSON: {payload[:120]}")
            return

        board_online = True
        with lock:
            post_reading(data)


def start_commands(client) -> None:
    global command_started
    if command_started:
        return
    command_started = True
    threading.Thread(target=command_loop, args=(client,), daemon=True).start()


def command_loop(client) -> None:
    global force_sync
    last = None
    while True:
        command = api("GET", "/device/command")
        if command is not None:
            desired = bool(command.get("relay"))
            if last is None or desired != last or force_sync:
                for topic in PUMP_SET_TOPICS:
                    client.publish(topic, PUMP_ON if desired else PUMP_OFF, qos=0)
                reason = "startup" if last is None else ("reconnect" if force_sync else "web")
                last = desired
                force_sync = False
                log(f"{reason} command -> pump {'ON' if desired else 'OFF'}")
        time.sleep(3)


def main() -> None:
    client = mqtt.Client(
        mqtt.CallbackAPIVersion.VERSION2,
        client_id="water-monitor-bridge",
    )
    if MQTT_USERNAME:
        client.username_pw_set(MQTT_USERNAME, MQTT_PASSWORD)
    client.on_connect = on_connect
    client.on_disconnect = on_disconnect
    client.on_message = on_message
    client.reconnect_delay_set(min_delay=2, max_delay=30)

    while True:
        try:
            log(f"connecting {MQTT_HOST}:{MQTT_PORT} base={MQTT_BASE}")
            client.connect(MQTT_HOST, MQTT_PORT, keepalive=30)
            client.loop_forever()
        except Exception as exc:
            log(f"connection failed: {exc}")
            time.sleep(5)


if __name__ == "__main__":
    main()
