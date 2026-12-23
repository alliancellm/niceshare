#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8080}"
PID_FILE="${SCRIPT_DIR}/.server.pid"
LOG_FILE="${SCRIPT_DIR}/.server.log"

is_managed_process() {
    local pid="$1"
    if [[ ! "$pid" =~ ^[0-9]+$ ]]; then
        return 1
    fi
    if ! kill -0 "$pid" 2>/dev/null; then
        return 1
    fi
    local comm
    comm="$(ps -p "$pid" -o comm= 2>/dev/null | tr -d '[:space:]' || true)"
    [[ "$comm" == php* ]]
}

is_port_in_use() {
    local port="$1"
    if command -v ss >/dev/null 2>&1; then
        ss -ltn 2>/dev/null | awk '{print $4}' | grep -Eq "(^|:)${port}$"
        return $?
    elif command -v lsof >/dev/null 2>&1; then
        lsof -iTCP:"${port}" -sTCP:LISTEN -Pn >/dev/null 2>&1
        return $?
    elif command -v php >/dev/null 2>&1; then
        php -r "\$s=@fsockopen('${HOST}', ${port}, \$e, \$s2, 1); if(\$s){fclose(\$s); exit(0);} exit(1);"
        return $?
    fi
    return 1
}

get_running_pid() {
    if [[ -f "$PID_FILE" ]]; then
        local pid
        pid="$(cat "$PID_FILE" 2>/dev/null || true)"
        if is_managed_process "$pid"; then
            echo "$pid"
            return 0
        fi
        rm -f "$PID_FILE"
    fi
    return 1
}

start_server() {
    if ! command -v php >/dev/null 2>&1; then
        echo "[HATA] 'php' komutu bulunamadı. Lütfen PHP 8+ kurun." >&2
        exit 1
    fi

    local existing_pid
    if existing_pid="$(get_running_pid)"; then
        echo "[BİLGİ] Sunucu zaten çalışıyor (PID: ${existing_pid})."
        exit 0
    fi

    if is_port_in_use "$PORT"; then
        echo "[HATA] Port ${PORT} başka bir süreç tarafından kullanılıyor. Farklı port ile deneyin: PORT=8081 ./server.sh start" >&2
        exit 1
    fi

    echo "[BAŞLATILIYOR] PHP geliştirme sunucusu http://${HOST}:${PORT} adresinde başlatılıyor..."
    nohup php -S "${HOST}:${PORT}" -t "${SCRIPT_DIR}" >> "${LOG_FILE}" 2>&1 </dev/null &
    local new_pid=$!
    echo "$new_pid" > "${PID_FILE}"

    sleep 0.5
    if is_managed_process "$new_pid"; then
        echo "[HAZIR] Sunucu çalışıyor -> http://${HOST}:${PORT} (PID: ${new_pid})"
        echo "[LOG]   ${LOG_FILE}"
    else
        rm -f "${PID_FILE}"
        echo "[HATA] Sunucu başlatılamadı. Son log satırları:" >&2
        tail -n 20 "${LOG_FILE}" >&2 || true
        exit 1
    fi
}

stop_server() {
    local pid
    if ! pid="$(get_running_pid)"; then
        echo "[BİLGİ] Çalışan kayıtlı sunucu bulunamadı."
        return 0
    fi

    echo "[DURDURULUYOR] Sunucu kapatılıyor (PID: ${pid})..."
    kill -TERM "$pid" 2>/dev/null || true

    local waited=0
    while is_managed_process "$pid" && [[ "$waited" -lt 50 ]]; do
        sleep 0.1
        waited=$((waited + 1))
    done

    if is_managed_process "$pid"; then
        echo "[UYARI] Zarif kapanma zaman aşımına uğradı, SIGKILL gönderiliyor (PID: ${pid})..."
        kill -KILL "$pid" 2>/dev/null || true
        sleep 0.2
    fi

    rm -f "${PID_FILE}"
    echo "[TAMAM] Sunucu durduruldu."
}

status_server() {
    local pid
    if pid="$(get_running_pid)"; then
        echo "[AKTİF] NiceShare yerel sunucusu çalışıyor (PID: ${pid}, Varsayılan URL: http://${HOST}:${PORT})"
    else
        echo "[PASİF] NiceShare yerel sunucusu çalışmıyor."
        return 1
    fi
}

show_logs() {
    if [[ ! -f "$LOG_FILE" ]]; then
        echo "[BİLGİ] Henüz log dosyası oluşmadı: ${LOG_FILE}"
        exit 0
    fi
    tail -n 50 -f "${LOG_FILE}"
}

usage() {
    echo "Kullanım: [HOST=127.0.0.1] [PORT=8080] $0 {start|stop|restart|status|logs}"
}

case "${1:-}" in
    start)   start_server ;;
    stop)    stop_server ;;
    restart) stop_server; start_server ;;
    status)  status_server ;;
    logs)    show_logs ;;
    *)       usage; exit 1 ;;
esac
