#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${ROOT_DIR}/public_html"
ENV_FILE="${APP_DIR}/.env"
ENV_EXAMPLE="${APP_DIR}/.env.example"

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

export PATH="${HOME}/.local/bin:${MARIADB_DIR}/bin:${PATH}"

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

echo "==================================================="
echo "  Starting Kirb Gebeya eCommerce Platform (Linux)"
echo "==================================================="

echo "[1/3] Ensuring local MariaDB is running on ${DB_HOST}:${DB_PORT}..."
if is_tcp_open "${DB_HOST}" "${DB_PORT}"; then
  echo "  MariaDB already listening on ${DB_HOST}:${DB_PORT}."
else
  MARIADBD_BIN="${MARIADB_DIR}/bin/mariadbd"
  if [[ ! -x "${MARIADBD_BIN}" ]]; then
    echo "Error: mariadbd not found at ${MARIADBD_BIN}" >&2
    exit 1
  fi
  nohup "${MARIADBD_BIN}" \
    --datadir="${MARIADB_DATA}" \
    --socket="${MARIADB_SOCK}" \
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
fi

echo "[2/3] Checking Laravel .env and database connectivity..."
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

if is_tcp_open "${HOST}" "${PORT}"; then
  echo "Error: Port ${PORT} is already in use on ${HOST}." >&2
  exit 1
fi

echo "[3/3] Precompiling views, starting queue worker, and launching server at http://${HOST}:${PORT}..."
echo
echo "Application URLs:"
echo "  - Home Page:        http://${HOST}:${PORT}"
echo "  - Admin Panel:      http://${HOST}:${PORT}/admin (or /login)"
echo
echo "Press Ctrl+C in this terminal to stop the server."
echo

"${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan view:cache >/dev/null 2>&1 || true

QUEUE_CONN="${QUEUE_CONNECTION:-database}"
QUEUE_WORKER_PID=""
cleanup_workers() {
  if [[ -n "${QUEUE_WORKER_PID}" ]] && kill -0 "${QUEUE_WORKER_PID}" 2>/dev/null; then
    kill "${QUEUE_WORKER_PID}" 2>/dev/null || true
  fi
}
trap cleanup_workers EXIT INT TERM

if [[ "${QUEUE_CONN}" != "sync" ]]; then
  QUEUE_CONNECTION="${QUEUE_CONN}" "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" \
    artisan queue:work "${QUEUE_CONN}" --sleep=1 --tries=3 --max-time=3600 \
    >/dev/null 2>&1 &
  QUEUE_WORKER_PID=$!
fi

if "${PHP_BIN}" -m | grep -qi '^swoole$'; then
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
    exec "${PHP_BIN}" "${PHP_EXTRA_FLAGS[@]}" swoole-server.php
else
  QUEUE_CONNECTION="${QUEUE_CONN}" \
    exec "${PHP_BIN}" -d error_reporting="E_ALL & ~E_DEPRECATED" artisan serve --host="${HOST}" --port="${PORT}" --no-reload
fi
