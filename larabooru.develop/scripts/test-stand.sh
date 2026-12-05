#!/usr/bin/env bash
#
# Стенд (2 ГБ RAM, 1 vCPU): прогон Pest последовательно, чанками, без --parallel.
#
# Полный прогон одной командой на стенде падал по памяти (OOM-killer на php;
# см. docs/deploy-stand.md §11). Здесь каждый чанк — отдельный процесс с
# `memory_limit`, поэтому память не накапливается между чанками, а падение
# одного каталога не мешает остальным. Тяжёлые группы (`Media`) идут
# пофайлово: они обрабатывают настоящие картинки/видео через Imagick/FFmpeg.
#
# Требует подготовленного тестового дерева: scripts/stand-test-setup.sh.
#
# Запуск:
#   sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh
#   sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --list
#   sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --group=Users
#   sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --file=tests/Feature/Users/AvatarTest.php
#
# Переменные: TEST_MEMORY_LIMIT (512M), TEST_CHUNK_TIMEOUT (1200 с),
#             TEST_HEAVY_GROUPS (Media).

set -uo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR" || {
    echo "Не удалось перейти в каталог приложения: $APP_DIR" >&2
    exit 2
}

MEMORY="${TEST_MEMORY_LIMIT:-512M}"
CHUNK_TIMEOUT="${TEST_CHUNK_TIMEOUT:-1200}"
HEAVY="${TEST_HEAVY_GROUPS:-Media}"
LOG="storage/logs/test-stand-$(date -u +%Y%m%dT%H%M%SZ).log"

ok=0
failed=0
declare -a FAILED=()

mkdir -p storage/logs
: > "$LOG"

# Логи прошлых прогонов не копим: 14 дней достаточно для разбора.
find storage/logs -maxdepth 1 -name 'test-stand-*.log' -mtime +14 -delete 2>/dev/null || true

if [[ ! -x vendor/bin/pest ]]; then
    echo "Нет vendor/bin/pest: тестовое дерево не подготовлено." >&2
    echo "Запусти scripts/stand-test-setup.sh (dev-зависимости живут отдельно от прода)." >&2
    exit 2
fi

if [[ ! -f public/build/manifest.json ]]; then
    echo "ВНИМАНИЕ: нет public/build/manifest.json — страницы с @vite упадут." >&2
    echo "Скопируй public/build из прод-приложения (scripts/stand-test-setup.sh делает это)." >&2
fi

NICE=()
if command -v nice >/dev/null 2>&1; then
    NICE=(nice -n 10)
fi
if command -v ionice >/dev/null 2>&1; then
    NICE+=(ionice -c2 -n7)
fi

run_chunk() {
    local name="$1"
    shift

    printf '== %-46s ' "$name"
    local start=$SECONDS

    "${NICE[@]}" timeout "$CHUNK_TIMEOUT" \
        php -d memory_limit="$MEMORY" vendor/bin/pest "$@" >>"$LOG" 2>&1
    local code=$?
    local duration=$((SECONDS - start))

    if [[ $code -eq 0 ]]; then
        printf 'OK  %4d с\n' "$duration"
        ok=$((ok + 1))
    elif [[ $code -eq 124 ]]; then
        printf 'ТАЙМАУТ %4d с\n' "$duration"
        FAILED+=("$name")
        failed=$((failed + 1))
    else
        printf 'FAIL (код %d) %4d с\n' "$code" "$duration"
        FAILED+=("$name")
        failed=$((failed + 1))
    fi
}

is_heavy() { [[ " ${HEAVY} " == *" $1 "* ]]; }

# --file=... | --group=... | --list | без аргументов — весь план.
mode="all"
only=""

for arg in "$@"; do
    case "$arg" in
        --list) mode="list" ;;
        --file=*) mode="file"; only="${arg#*=}" ;;
        --group=*) mode="group"; only="${arg#*=}" ;;
        *) echo "Неизвестный аргумент: $arg" >&2; exit 2 ;;
    esac
done

if [[ "$mode" == "file" ]]; then
    if [[ ! -f "$only" ]]; then
        echo "Нет файла: $only" >&2
        exit 2
    fi
    PLAN=("file:$only")
elif [[ "$mode" == "group" ]]; then
    if [[ -d "tests/Feature/$only" ]]; then
        target="tests/Feature/$only"
    elif [[ "$only" == "Unit" ]]; then
        target="tests/Unit"
    else
        echo "Нет группы: $only" >&2
        exit 2
    fi
    if is_heavy "$only"; then
        PLAN=()
        for file in "$target"/*.php; do
            PLAN+=("file:$file")
        done
    else
        PLAN=("group:$target")
    fi
else
    PLAN=("group:tests/Unit")

    # Файлы верхнего уровня `tests/Feature/*.php` не входят ни в один каталог:
    # без этого цикла полный прогон молча пропускал 11 файлов (включая
    # `TestingEnvironmentTest` — страж изоляции тестовой БД).
    for file in tests/Feature/*.php; do
        PLAN+=("file:$file")
    done

    for dir in tests/Feature/*/; do
        name="$(basename "$dir")"
        if is_heavy "$name"; then
            for file in "$dir"*.php; do
                PLAN+=("file:$file")
            done
        else
            PLAN+=("group:$dir")
        fi
    done
fi

if [[ "$mode" == "list" ]]; then
    printf '%s\n' "${PLAN[@]}"
    exit 0
fi

echo "Память на чанк: $MEMORY, таймаут: ${CHUNK_TIMEOUT} с, тяжёлые группы: $HEAVY"
echo "Лог: $LOG"
echo

for item in "${PLAN[@]}"; do
    # `file:` и `group:` запускаются одинаково — Pest принимает и файл, и каталог.
    run_chunk "${item#*:}" "${item#*:}"
done

echo
printf 'Итого: %d OK, %d с проблемами\n' "$ok" "$failed"
printf 'Лог: %s\n' "$LOG"

if ((failed > 0)); then
    printf 'Проблемные чанки: %s\n' "${FAILED[*]}"
    exit 1
fi

exit 0
