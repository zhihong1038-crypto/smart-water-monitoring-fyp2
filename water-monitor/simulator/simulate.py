#!/usr/bin/env python3
"""
Bench-rig simulator — posts telemetry exactly like the ESP32 firmware.

Use it to demo the AI layer without hardware, or to generate labelled episodes
for the evaluation chapter.

Examples
--------
  # normal household usage, 5s readings
  python3 simulate.py --scenario normal

  # a slow leak with the pump OFF -> triggers continuous_leak + auto-shutoff
  python3 simulate.py --scenario leak --leak-rate 0.45

  # a burst pipe
  python3 simulate.py --scenario burst

  # usage events plus a background leak
  python3 simulate.py --scenario mixed --leak-rate 0.35

Only the Python standard library is used.
"""

import argparse
import json
import random
import signal
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone

PULSES_PER_LITRE = 5880.0

running = True


def _stop(_signum, _frame):
    global running
    running = False
    print("\n[sim] stopping…")


def request(method, url, token, payload=None, timeout=8):
    data = json.dumps(payload).encode() if payload is not None else None
    req = urllib.request.Request(url, data=data, method=method)
    req.add_header("Authorization", "Bearer " + token)
    req.add_header("Accept", "application/json")
    if data is not None:
        req.add_header("Content-Type", "application/json")

    with urllib.request.urlopen(req, timeout=timeout) as resp:
        body = resp.read().decode()
        return json.loads(body) if body else {}


def scenario_flow(scenario, elapsed, leak_rate, rng, relay):
    """
    Returns (flow_lpm, relay_state, label).

    `relay` is the state commanded by the server; the simulator treats it as
    the pump. A leak is independent of the pump, which is exactly the failure
    mode the detector looks for.
    """
    leak = leak_rate if scenario in ("leak", "mixed") else 0.0

    if scenario == "leak":
        return max(leak, 0.0), False, "leak"

    if scenario == "burst":
        return (8.5 + rng.uniform(-0.4, 0.4)) if relay else leak, relay, "burst"

    if scenario == "normal":
        # 45s of use every 2 minutes while the pump is energised.
        phase = elapsed % 120
        if relay and phase < 45:
            return 9.0 + rng.uniform(-1.5, 1.5) + leak, relay, "usage"
        return leak, relay, "idle"

    if scenario == "mixed":
        phase = elapsed % 180
        if relay and (phase < 35 or 90 <= phase < 120):
            return 8.5 + rng.uniform(-1.5, 1.5) + leak, relay, "usage"
        return leak, relay, "idle"

    return 0.0, relay, "idle"


def main():
    parser = argparse.ArgumentParser(description="Smart Water Monitor simulator")
    parser.add_argument("--base-url", default="http://localhost:8090/api/v1")
    parser.add_argument("--token", default="wtr_demo_device_0001")
    parser.add_argument("--scenario", default="normal",
                        choices=["normal", "leak", "burst", "mixed", "idle"])
    parser.add_argument("--interval", type=float, default=5.0, help="seconds between readings")
    parser.add_argument("--duration", type=float, default=0, help="stop after N seconds (0 = forever)")
    parser.add_argument("--leak-rate", type=float, default=0.45, help="L/min background leak")
    parser.add_argument("--seed", type=int, default=7)
    args = parser.parse_args()

    rng = random.Random(args.seed)
    signal.signal(signal.SIGINT, _stop)
    signal.signal(signal.SIGTERM, _stop)

    base = args.base_url.rstrip("/")
    relay = False
    started = time.time()
    sent = 0
    failures = 0

    print(f"[sim] {base} scenario={args.scenario} token={args.token[:18]}…")

    while running:
        elapsed = time.time() - started
        if args.duration and elapsed > args.duration:
            break

        # Poll the relay command exactly like the firmware does.
        try:
            cmd = request("GET", base + "/device/command", args.token)
            relay = bool(cmd.get("relay", relay))
            failures = 0
        except (urllib.error.URLError, urllib.error.HTTPError, TimeoutError) as exc:
            failures += 1
            if failures == 1:
                print(f"[sim] command poll failed: {exc}")

        flow, relay_state, label = scenario_flow(args.scenario, elapsed, args.leak_rate, rng, relay)

        litres = flow * args.interval / 60.0
        reading = {
            "recorded_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
            "pulses": int(round(litres * PULSES_PER_LITRE)),
            "litres": round(litres, 4),
            "flow_lpm": round(flow, 3),
            "relay_state": relay_state,
            "rssi": rng.randint(-70, -52),
            "source": "simulator",
        }

        try:
            result = request("POST", base + "/telemetry", args.token,
                             {"firmware_version": "sim-1.0", "readings": [reading]})
            sent += 1
            relay = bool(result.get("command", {}).get("relay", relay))
            print(f"\r[sim] {label:<6} flow={flow:5.2f} L/min relay={'ON ' if relay else 'OFF'} "
                  f"sent={sent} leaks={args.leak_rate if args.scenario in ('leak', 'mixed') else 0}  ",
                  end="", flush=True)
        except (urllib.error.URLError, urllib.error.HTTPError, TimeoutError) as exc:
            print(f"\n[sim] telemetry failed: {exc}")

        time.sleep(args.interval)

    print(f"\n[sim] done — {sent} readings sent")


if __name__ == "__main__":
    main()
