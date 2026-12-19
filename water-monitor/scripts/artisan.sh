#!/usr/bin/env bash
# Run an artisan command inside the PHP container.
#   ./scripts/artisan.sh migrate:fresh --seed
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

docker run --rm \
  --platform linux/amd64 \
  --security-opt seccomp=unconfined \
  -v "${ROOT}/backend:/app" \
  -w /app \
  php:8.4-cli \
  php artisan "$@"
