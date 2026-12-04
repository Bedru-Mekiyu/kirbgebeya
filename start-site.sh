#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${ROOT_DIR}/public_html"
ENV_FILE="${APP_DIR}/.env"
ENV_EXAMPLE="${APP_DIR}/.env.example"
LOG_DIR="${APP_DIR}/storage/logs"
SERVER_PID_FILE="${LOG_DIR}/local-server.pid"
WORKER_PID_FILE="${LOG_DIR}/queue-worker.pid"
WORKER_LOG_FILE="${LOG_DIR}/queue-worker.log"

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8001}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3307}"
DB_DATABASE="${DB_DATABASE:-kirbgebeya}"
DB_USERNAME="${DB_USERNAME:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"

MARIADB_DIR="${MARIADB_DIR:-${HOME}/.local/opt/mariadb}"
MARIADB_DATA="${MARIADB_DATA:-${HOME}/.local/opt/mariadb-data}"
MARIADB_SOCK="${MARIADB_SOCK:-${MARIADB_DATA}/mysql.sock}"
MARIADB_LOG="${MARIADB_LOG:-${MARIADB_DATA}/server.log}"
MARIADB_PID_FILE="${MARIADB_DATA}/mariadbd.pid"

export PATH="${HOME}/.local/bin:${MARIADB_DIR}/bin:${PATH}"

MODE="start"
USE_ARTISAN=0
START_WORKER=1

usage() {
  cat <<EOF
Usage: $(basename "$0") [OPTIONS]

Run and manage all local Kirb Gebeya services (MariaDB, queue worker, web/API server).

Options:
  --artisan     Use 'php artisan serve' instead of Swoole (useful for live PHP edits)
  --no-worker   Skip starting the background 'artisan queue:work' process
  --test        Ensure local DB and .env are ready, run 'php artisan test', and exit
  --status      Show status of local MariaDB, web server, and queue worker
  --stop        Stop local web server, queue worker, and local MariaDB
  -h, --help    Show this help message

Environment overrides:
  HOST (default: 127.0.0.1), PORT (default: 8001),
  DB_HOST (default: 127.0.0.1), DB_PORT (default: 3307), DB_DATABASE (default: kirbgebeya),
  QUEUE_CONNECTION (default: database)
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --artisan)
      USE_ARTISAN=1
      ;;
    --no-worker)
      START_WORKER=0
      ;;
    --test)
      MODE="test"
      ;;
    --status)
      MODE="status"
      ;;
    --stop)
      MODE="stop"
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      usage >&2
      exit 1
      ;;
  esac
  shift
done

PHP_BIN="$(command -v php || true)"
if [[ -z "${PHP_BIN}" && -x "${HOME}/.local/bin/php" ]]; then
  PHP_BIN="${HOME}/.local/bin/php"
fi
if [[ -z "${PHP_BIN}" ]]; then
  echo "Error: php binary not found in PATH or ${HOME}/.local/bin/php" >&2
  exit 1
fi

is_tcp_open() {
  local host="$1"
  local port="$2"
  "${PHP_BIN}" -r '
    $fp = @fsockopen($argv[1], (int)$argv[2], $errno, $errstr, 1.0);
    if ($fp) { fclose($fp); exit(0); }
    exit(1);
  ' "$host" "$port"
}

set_env_var() {
  local key="$1"
  local value="$2"
  "${PHP_BIN}" -r '
    $file = $argv[1];
    $key = $argv[2];
    $val = $argv[3];
    $content = file_get_contents($file);
    $needsQuotes = preg_match("/[\s#\"'\'']/", $val) === 1;
    $formatted = $needsQuotes ? "\"" . str_replace(["\\", "\""], ["\\\\", "\\\""], $val) . "\"" : $val;
    $line = $key . "=" . $formatted;
    $pattern = "/^" . preg_quote($key, "/") . "=.*$/m";
    if (preg_match($pattern, $content)) {
      $content = preg_replace($pattern, str_replace(["\\", "$"], ["\\\\", "\\$"], $line), $content, 1);
    } else {
      if ($content !== "" && substr($content, -1) !== "\n") {
        $content .= "\n";
      }
      $content .= $line . "\n";
    }
    file_put_contents($file, $content);
  ' "$ENV_FILE" "$key" "$value"
}

find_mariadb_pids() {
  pgrep -f "mariadbd.*--datadir=${MARIADB_DATA}" || true
}

find_worker_pids() {
  if [[ -f "${WORKER_PID_FILE}" ]]; then
    local pid
    pid="$(cat "${WORKER_PID_FILE}" 2>/dev/null || true)"
    if [[ -n "${pid}" ]] && kill -0 "${pid}" 2>/dev/null; then
      echo "${pid}"
      return
    fi
  fi
  pgrep -f "artisan queue:work" || true
}

find_server_pids() {
  local pids=""
  if [[ -f "${SERVER_PID_FILE}" ]]; then
    local pid
    pid="$(cat "${SERVER_PID_FILE}" 2>/dev/null || true)"
    if [[ -n "${pid}" ]] && kill -0 "${pid}" 2>/dev/null; then
      pids="${pid}"
    fi
  fi
  local matched
  matched="$(pgrep -f "(swoole-server\.php|artisan serve.*--port=${PORT}|-S ${HOST}:${PORT})" || true)"
  printf '%s\n%s\n' "${pids}" "${matched}" | awk 'NF && !seen[$0]++'
}

stop_pid_list() {
  local label="$1"
  shift
  local pids=("$@")
  if [[ ${#pids[@]} -eq 0 ]]; then
    echo "  ${label}: not running"
    return
  fi

  echo "  Stopping ${label} (PID: ${pids[*]})..."
  kill "${pids[@]}" 2>/dev/null || true
  for _ in $(seq 1 20); do
    local still_alive=0
    for pid in "${pids[@]}"; do
      if kill -0 "${pid}" 2>/dev/null; then
        still_alive=1
        break
      fi
    done
    if [[ ${still_alive} -eq 0 ]]; then
      return
    fi
    sleep 0.25
  done
  kill -9 "${pids[@]}" 2>/dev/null || true
}

print_status() {
  echo "Kirb Gebeya Local Services Status:"
  if is_tcp_open "${DB_HOST}" "${DB_PORT}"; then
    local db_pids
    db_pids="$(find_mariadb_pids | tr '\n' ' ')"
    echo "  MariaDB (${DB_HOST}:${DB_PORT}): running${db_pids:+ (PID: ${db_pids% })}"
  else
    echo "  MariaDB (${DB_HOST}:${DB_PORT}): stopped"
  fi

  if is_tcp_open "${HOST}" "${PORT}"; then
    local srv_pids
    srv_pids="$(find_server_pids | tr '\n' ' ')"
    echo "  Web/API (http://${HOST}:${PORT}): listening${srv_pids:+ (PID: ${srv_pids% })}"
  else
    echo "  Web/API (http://${HOST}:${PORT}): stopped"
  fi

  local wrk_pids
  wrk_pids="$(find_worker_pids | tr '\n' ' ')"
  if [[ -n "${wrk_pids// /}" ]]; then
    echo "  Queue worker: running (PID: ${wrk_pids% })"
  else
    echo "  Queue worker: stopped"
  fi
}

stop_all() {
  echo "Stopping local Kirb Gebeya services..."
  local srv_pids=()
  local wrk_pids=()
  local db_pids=()
  mapfile -t srv_pids < <(find_server_pids)
  mapfile -t wrk_pids < <(find_worker_pids)
  mapfile -t db_pids < <(find_mariadb_pids)

  stop_pid_list "Web/API server" "${srv_pids[@]}"
  stop_pid_list "Queue worker" "${wrk_pids[@]}"
  stop_pid_list "MariaDB" "${db_pids[@]}"

  rm -f "${SERVER_PID_FILE}" "${WORKER_PID_FILE}" "${MARIADB_PID_FILE}"
  echo "Done."
}

ensure_mariadb() {
  echo "[1/3] Ensuring local MariaDB is running on ${DB_HOST}:${DB_PORT}..."
  if is_tcp_open "${DB_HOST}" "${DB_PORT}"; then
    echo "  MariaDB already listening on ${DB_HOST}:${DB_PORT}."
    return
  fi

  local mariadbd_bin="${MARIADB_DIR}/bin/mariadbd"
  if [[ ! -x "${mariadbd_bin}" ]]; then
    echo "Error: mariadbd not found at ${mariadbd_bin}" >&2
    exit 1
  fi

  nohup "${mariadbd_bin}" \
    --datadir="${MARIADB_DATA}" \
    --socket="${MARIADB_SOCK}" \
    --pid-file="${MARIADB_PID_FILE}" \
    --port="${DB_PORT}" \
    --bind-address="${DB_HOST}" \
    --max-connections=500 \
    --thread-cache-size=64 \
    --innodb-buffer-pool-size=536870912 \
    --log-error="${MARIADB_LOG}" \
    >/dev/null 2>&1 &

  for _ in $(seq 1 30); do
    if is_tcp_open "${DB_HOST}" "${DB_PORT}"; then
      break
    fi
    sleep 0.5
  done

  if ! is_tcp_open "${DB_HOST}" "${DB_PORT}"; then
    echo "Error: MariaDB failed to start on ${DB_HOST}:${DB_PORT}. Check ${MARIADB_LOG}." >&2
    exit 1
  fi
  echo "  MariaDB started on ${DB_HOST}:${DB_PORT}."
}

ensure_laravel_ready() {
  echo "[2/3] Checking Laravel .env, dependencies, and caches..."
  if [[ ! -f "${APP_DIR}/vendor/autoload.php" ]]; then
    echo "Error: Missing ${APP_DIR}/vendor/autoload.php. Run 'composer install' inside public_html first." >&2
    exit 1
  fi

  mkdir -p "${LOG_DIR}"

  if [[ ! -f "${ENV_FILE}" ]]; then
    if [[ ! -f "${ENV_EXAMPLE}" ]]; then
      echo "Error: Missing ${ENV_EXAMPLE}; cannot initialize ${ENV_FILE}." >&2
      exit 1
    fi
    cp "${ENV_EXAMPLE}" "${ENV_FILE}"
    set_env_var "APP_NAME" "Kirb Gebeya"
    set_env_var "APP_URL" "http://${HOST}:${PORT}"
    set_env_var "DEFAULT_LANGUAGE" "en"
    set_env_var "FILESYSTEM_DRIVER" "local"
    set_env_var "FORCE_HTTPS" "Off"
    set_env_var "DB_CONNECTION" "mysql"
    set_env_var "DB_HOST" "${DB_HOST}"
    set_env_var "DB_PORT" "${DB_PORT}"
    set_env_var "DB_DATABASE" "${DB_DATABASE}"
    set_env_var "DB_USERNAME" "${DB_USERNAME}"
    set_env_var "DB_PASSWORD" "${DB_PASSWORD}"
    echo "  Created ${ENV_FILE} from .env.example."
  else
    set_env_var "APP_URL" "http://${HOST}:${PORT}"
    set_env_var "DB_HOST" "${DB_HOST}"
    set_env_var "DB_PORT" "${DB_PORT}"
    set_env_var "DB_DATABASE" "${DB_DATABASE}"
  fi

  cd "${APP_DIR}"

  if grep -Eq '^APP_KEY=\s*$' "${ENV_FILE}" || ! grep -Eq '^APP_KEY=' "${ENV_FILE}"; then
    "${PHP_BIN}" artisan key:generate --force
  fi

  if [[ ! -L "${APP_DIR}/public/storage" && ! -e "${APP_DIR}/public/storage" ]]; then
    "${PHP_BIN}" artisan storage:link || true
  fi

  "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan config:clear >/dev/null 2>&1 || true
  "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan route:clear >/dev/null 2>&1 || true
}

if [[ "${MODE}" == "status" ]]; then
  print_status
  exit 0
fi

if [[ "${MODE}" == "stop" ]]; then
  stop_all
  exit 0
fi

echo "==================================================="
echo "  Kirb Gebeya Local Platform (Linux)"
echo "==================================================="

ensure_mariadb
ensure_laravel_ready

if [[ "${MODE}" == "test" ]]; then
  echo "[3/3] Running full PHPUnit test suite..."
  cd "${APP_DIR}"
  exec "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan test
fi

if is_tcp_open "${HOST}" "${PORT}"; then
  echo "Error: Port ${PORT} is already in use on ${HOST}. Run './start-site.sh --stop' or set PORT=8002." >&2
  exit 1
fi

echo "[3/3] Caching views, starting queue worker, and launching server at http://${HOST}:${PORT}..."
"${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan view:cache >/dev/null 2>&1 || true

QUEUE_CONN="${QUEUE_CONNECTION:-database}"
SERVER_PID=""
QUEUE_WORKER_PID=""

cleanup_processes() {
  if [[ -n "${QUEUE_WORKER_PID}" ]] && kill -0 "${QUEUE_WORKER_PID}" 2>/dev/null; then
    kill "${QUEUE_WORKER_PID}" 2>/dev/null || true
    wait "${QUEUE_WORKER_PID}" 2>/dev/null || true
  fi
  if [[ -n "${SERVER_PID}" ]] && kill -0 "${SERVER_PID}" 2>/dev/null; then
    pkill -P "${SERVER_PID}" 2>/dev/null || true
    kill "${SERVER_PID}" 2>/dev/null || true
    wait "${SERVER_PID}" 2>/dev/null || true
  fi
  rm -f "${SERVER_PID_FILE}" "${WORKER_PID_FILE}"
}
trap cleanup_processes EXIT INT TERM

if [[ "${START_WORKER}" -eq 1 && "${QUEUE_CONN}" != "sync" ]]; then
  QUEUE_CONNECTION="${QUEUE_CONN}" "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" \
    artisan queue:work "${QUEUE_CONN}" --sleep=1 --tries=3 --max-time=3600 \
    >>"${WORKER_LOG_FILE}" 2>&1 &
  QUEUE_WORKER_PID=$!
  echo "${QUEUE_WORKER_PID}" > "${WORKER_PID_FILE}"
  echo "  Queue worker started (PID: ${QUEUE_WORKER_PID}, log: public_html/storage/logs/queue-worker.log)."
fi

SERVER_MODE="artisan"
if [[ "${USE_ARTISAN}" -eq 0 ]] && "${PHP_BIN}" -m | grep -qi '^swoole$'; then
  SERVER_MODE="swoole"
  CACHE_DRV="${CACHE_DRIVER:-}"
  SESSION_DRV="${SESSION_DRIVER:-}"
  PHP_EXTRA_FLAGS=(-d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M -d error_reporting="E_ALL & ~E_DEPRECATED")
  if "${PHP_BIN}" -m | grep -qi '^apcu$'; then
    PHP_EXTRA_FLAGS+=(-d apc.enable_cli=1 -d apc.shm_size=128M)
    CACHE_DRV="${CACHE_DRV:-apc}"
    SESSION_DRV="${SESSION_DRV:-apc}"
  fi
  SWOOLE_HOST="${HOST}" SWOOLE_PORT="${PORT}" QUEUE_CONNECTION="${QUEUE_CONN}" \
    CACHE_DRIVER="${CACHE_DRV:-file}" SESSION_DRIVER="${SESSION_DRV:-file}" \
    "${PHP_BIN}" "${PHP_EXTRA_FLAGS[@]}" swoole-server.php &
  SERVER_PID=$!
else
  QUEUE_CONNECTION="${QUEUE_CONN}" \
    "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" \
    artisan serve --host="${HOST}" --port="${PORT}" --no-reload &
  SERVER_PID=$!
fi
echo "${SERVER_PID}" > "${SERVER_PID_FILE}"

for _ in $(seq 1 20); do
  if is_tcp_open "${HOST}" "${PORT}"; then
    break
  fi
  if ! kill -0 "${SERVER_PID}" 2>/dev/null; then
    echo "Error: Web server exited unexpectedly during startup." >&2
    exit 1
  fi
  sleep 0.25
done

HTTP_STATUS="$(curl -s -o /dev/null -w '%{http_code}' "http://${HOST}:${PORT}/" || echo "000")"
echo
echo "Application URLs (${SERVER_MODE} mode, HTTP / -> ${HTTP_STATUS}):"
echo "  - Storefront:       http://${HOST}:${PORT}"
echo "  - Admin Panel:      http://${HOST}:${PORT}/admin"
echo "  - Seller Panel:     http://${HOST}:${PORT}/seller/login"
echo "  - API v2 Health:    http://${HOST}:${PORT}/api/v2/categories"
echo
echo "Press Ctrl+C to stop the web server and queue worker (use './start-site.sh --stop' to also stop MariaDB)."
echo

wait "${SERVER_PID}"
