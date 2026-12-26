#!/usr/bin/env bash
# Runs the contract tests against a Prism mock server built from spec/openapi.json.
# Prism's --errors mode rejects requests that do not match the spec.
#
# Env: PORT (default 4014), PHP_BIN (default php).
set -euo pipefail

cd "$(dirname "$0")/.."

PORT="${PORT:-4014}"
PHP_BIN="${PHP_BIN:-php}"
PRISM_URL="http://127.0.0.1:${PORT}"
LOG_FILE="$(mktemp -t prism-log.XXXXXX)"

http_status() {
  curl -s -o /dev/null -w '%{http_code}' --max-time 2 "${PRISM_URL}/v1/messages/usage" || true
}

if [[ "$(http_status)" != "000" ]]; then
  echo "Port ${PORT} is already in use; set PORT to a free port." >&2
  exit 1
fi

# Job control gives Prism its own process group, so the whole npx -> node tree can be stopped.
set -m
npx -y @stoplight/prism-cli@5 mock --errors -h 127.0.0.1 -p "${PORT}" spec/openapi.json >"${LOG_FILE}" 2>&1 &
PRISM_PID=$!
set +m

cleanup() {
  kill -TERM -- "-${PRISM_PID}" 2>/dev/null || kill -TERM "${PRISM_PID}" 2>/dev/null || true
  wait "${PRISM_PID}" 2>/dev/null || true
  rm -f "${LOG_FILE}"
}
trap cleanup EXIT

echo "Starting Prism on ${PRISM_URL}..."
for _ in $(seq 1 120); do
  if [[ "$(http_status)" != "000" ]]; then
    break
  fi
  if ! kill -0 "${PRISM_PID}" 2>/dev/null; then
    echo "Prism exited early:" >&2
    cat "${LOG_FILE}" >&2
    exit 1
  fi
  sleep 1
done

if [[ "$(http_status)" == "000" ]]; then
  echo "Prism did not start within 120 s:" >&2
  cat "${LOG_FILE}" >&2
  exit 1
fi

status=0
PRISM_URL="${PRISM_URL}" "${PHP_BIN}" vendor/bin/phpunit --testsuite contract || status=$?

if [[ ${status} -ne 0 ]]; then
  echo "--- Prism log (last 60 lines) ---" >&2
  tail -n 60 "${LOG_FILE}" >&2
fi

exit "${status}"
