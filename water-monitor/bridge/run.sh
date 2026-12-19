#!/usr/bin/env bash
# Start the MQTT -> Laravel bridge with the local .env.
set -euo pipefail
cd "$(dirname "$0")"

if [[ ! -f .env ]]; then
  echo "bridge/.env is missing. Copy .env.example and fill it in."
  exit 1
fi

set -a
# shellcheck disable=SC1091
. ./.env
set +a

exec python3 mqtt_bridge.py
