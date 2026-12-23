#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE_FILE="${COMPOSE_FILE:-${ROOT_DIR}/docker-compose.prod.yml}"
ENV_FILE="${ENV_FILE:-${ROOT_DIR}/.env.production}"
RESTORE_DB_NAME="${RESTORE_DB_NAME:-}"
RESTORE_VOLUME="${RESTORE_VOLUME:-}"
AUTO_YES=0
BACKUP_DIR=""

usage() {
    echo "Usage: scripts/restore.sh <backup-dir> [--yes]" >&2
    echo "Set RESTORE_DB_NAME to restore into a scratch database; set RESTORE_VOLUME to restore uploads into a scratch volume." >&2
}

for arg in "$@"; do
    case "$arg" in
        --yes) AUTO_YES=1 ;;
        -h|--help) usage; exit 0 ;;
        *)
            if [ -n "$BACKUP_DIR" ]; then
                usage
                exit 1
            fi
            BACKUP_DIR="$arg"
            ;;
    esac
done

if [ -z "$BACKUP_DIR" ] || [ ! -d "$BACKUP_DIR" ]; then
    usage
    exit 1
fi

if [[ "$BACKUP_DIR" != /* ]]; then
    BACKUP_DIR="${ROOT_DIR}/${BACKUP_DIR}"
fi

if [[ "$ENV_FILE" != /* ]]; then
    ENV_FILE="${ROOT_DIR}/${ENV_FILE}"
fi

if [[ ! -f "$ENV_FILE" ]]; then
    echo "Restore failed: environment file not found at ${ENV_FILE}" >&2
    exit 1
fi

if [[ ! -f "${BACKUP_DIR}/database.dump" || ! -f "${BACKUP_DIR}/uploads.tar.gz" ]]; then
    echo "Restore failed: backup must contain database.dump and uploads.tar.gz" >&2
    exit 1
fi

if [ -f "${BACKUP_DIR}/SHA256SUMS" ]; then
    echo "Verifying backup checksums..."
    if command -v sha256sum >/dev/null 2>&1; then
        (cd "$BACKUP_DIR" && sha256sum -c SHA256SUMS >/dev/null)
    else
        (cd "$BACKUP_DIR" && shasum -a 256 -c SHA256SUMS >/dev/null)
    fi
fi

if [[ -n "$RESTORE_DB_NAME" && ! "$RESTORE_DB_NAME" =~ ^[A-Za-z0-9_][A-Za-z0-9_-]*$ ]]; then
    echo "Restore failed: RESTORE_DB_NAME contains invalid characters" >&2
    exit 1
fi

if [[ -n "$RESTORE_VOLUME" && ! "$RESTORE_VOLUME" =~ ^[A-Za-z0-9_][A-Za-z0-9_.-]*$ ]]; then
    echo "Restore failed: RESTORE_VOLUME contains invalid characters" >&2
    exit 1
fi

compose() {
    local project_args=()

    if [[ -n "${COMPOSE_PROJECT_NAME:-}" ]]; then
        project_args=(-p "${COMPOSE_PROJECT_NAME}")
    fi

    PROD_ENV_FILE="$ENV_FILE" docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "${project_args[@]}" "$@"
}

if [[ "${RESTORE_CONFIRM:-}" != "YES" && "$AUTO_YES" -ne 1 ]]; then
    echo "This will overwrite the target database${RESTORE_DB_NAME:+ (${RESTORE_DB_NAME})} and uploads."
    read -r -p "Type RESTORE to continue: " answer

    if [ "$answer" != "RESTORE" ]; then
        echo "Restore cancelled."
        exit 1
    fi
fi

TARGET_DB="$RESTORE_DB_NAME"

if [ -z "$TARGET_DB" ]; then
    TARGET_DB="$(compose --profile ops run --rm -T --no-deps --entrypoint sh dbtool -c 'printf %s "${DB_DATABASE:-}"')"
fi

if [ -z "$TARGET_DB" ]; then
    echo "Restore failed: could not determine target database" >&2
    exit 1
fi

if [ -n "$RESTORE_DB_NAME" ]; then
    echo "Preparing scratch database ${TARGET_DB}..."
    compose --profile ops run --rm -T --no-deps --entrypoint sh dbtool -c \
        'PGPASSWORD="${DB_PASSWORD:-}" dropdb --if-exists --force -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME}" "$1" && PGPASSWORD="${DB_PASSWORD:-}" createdb -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME}" -O "${DB_USERNAME}" "$1"' \
        sh "$TARGET_DB"
fi

echo "Restoring database into ${TARGET_DB}..."
compose --profile ops run --rm -T --no-deps --entrypoint sh dbtool -c \
    'PGPASSWORD="${DB_PASSWORD:-}" pg_restore -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME}" -d "$1" --clean --if-exists --no-owner --no-privileges --single-transaction --exit-on-error' \
    sh "$TARGET_DB" < "${BACKUP_DIR}/database.dump"

echo "Restoring uploads..."
if [ -n "$RESTORE_VOLUME" ]; then
    DOCKER_VOLUME="$RESTORE_VOLUME"
    docker volume create "$DOCKER_VOLUME" >/dev/null
    APP_IMAGE="${APP_IMAGE:-$(compose --profile ops config --images | awk '!/^postgres:/ && !/^node:/ && NF {print; exit}')}"

    if [ -z "$APP_IMAGE" ]; then
        echo "Restore failed: could not determine app image for scratch volume" >&2
        exit 1
    fi

    docker run --rm -i -v "${DOCKER_VOLUME}:/restore" --entrypoint sh "$APP_IMAGE" -c \
        'find /restore -mindepth 1 -maxdepth 1 -exec rm -rf {} + && tar -xzf - -C /restore' \
        < "${BACKUP_DIR}/uploads.tar.gz"
    echo "Uploads restored into volume ${DOCKER_VOLUME}."
else
    compose run --rm -T --no-deps --entrypoint sh app -c \
        'find /var/www/html/storage/app/public -mindepth 1 -maxdepth 1 -exec rm -rf {} + && tar -xzf - -C /var/www/html/storage/app/public' \
        < "${BACKUP_DIR}/uploads.tar.gz"
    echo "Uploads restored into the compose uploads volume."
fi

echo "Restore complete: database=${TARGET_DB}${RESTORE_VOLUME:+, uploads_volume=${RESTORE_VOLUME}}"
