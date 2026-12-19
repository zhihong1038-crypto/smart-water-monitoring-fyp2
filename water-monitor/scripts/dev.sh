#!/usr/bin/env bash
# Start the Laravel dev server in Docker.
#
# This host is a 32-bit userland, so we pin the platform and disable the old
# seccomp profile (it otherwise blocks the amd64 PHP binary). On a normal
# amd64 host you can drop the --platform/--security-opt flags.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${PORT:-8090}"

docker rm -f water-app >/dev/null 2>&1 || true

docker run -d --name water-app \
  --platform linux/amd64 \
  --security-opt seccomp=unconfined \
  -p "${PORT}:8000" \
  -v "${ROOT}/backend:/app" \
  -w /app \
  php:8.4-cli \
  php artisan serve --host=0.0.0.0 --port=8000 >/dev/null

echo "Water monitor running at http://localhost:${PORT}"
echo "Demo login: owner@water.test / password"
