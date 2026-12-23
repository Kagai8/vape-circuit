#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE_FILE="${COMPOSE_FILE:-${ROOT_DIR}/docker-compose.prod.yml}"
ENV_FILE="${ENV_FILE:-${ROOT_DIR}/.env.production}"
BACKUP_DIR="${BACKUP_DIR:-${ROOT_DIR}/backups}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
RETENTION_COUNT="${BACKUP_RETENTION_COUNT:-10}"

if [[ "$ENV_FILE" != /* ]]; then
    ENV_FILE="${ROOT_DIR}/${ENV_FILE}"
fi

if [[ ! -f "$ENV_FILE" ]]; then
    echo "Backup failed: environment file not found at ${ENV_FILE}" >&2
    exit 1
fi

compose() {
    local project_args=()

    if [[ -n "${COMPOSE_PROJECT_NAME:-}" ]]; then
        project_args=(-p "${COMPOSE_PROJECT_NAME}")
    fi

    PROD_ENV_FILE="$ENV_FILE" docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "${project_args[@]}" "$@"
}

mkdir -p "$BACKUP_DIR"

TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
TARGET_DIR="${BACKUP_DIR}/backup-${TIMESTAMP}"

if ! mkdir "$TARGET_DIR" 2>/dev/null; then
    echo "Backup failed: ${TARGET_DIR} already exists" >&2
    exit 1
fi

cleanup_on_error() {
    echo "Backup failed; removing incomplete backup directory ${TARGET_DIR}" >&2
    rm -rf "$TARGET_DIR"
}

trap cleanup_on_error ERR

echo "Backing up database..."
compose --profile ops run --rm -T --no-deps --entrypoint sh dbtool -c \
    'PGPASSWORD="${DB_PASSWORD:-}" pg_dump -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME}" -d "${DB_DATABASE}" --format=custom --no-owner --no-privileges' \
    > "${TARGET_DIR}/database.dump"

echo "Backing up uploaded files..."
compose exec -T app tar -czf - -C /var/www/html/storage/app/public . \
    > "${TARGET_DIR}/uploads.tar.gz"

cat > "${TARGET_DIR}/manifest.txt" <<EOF
created_at=${TIMESTAMP}
compose_file=${COMPOSE_FILE}
database_dump=database.dump
uploads_archive=uploads.tar.gz
EOF

if command -v sha256sum >/dev/null 2>&1; then
    (cd "$TARGET_DIR" && sha256sum database.dump uploads.tar.gz > SHA256SUMS)
else
    (cd "$TARGET_DIR" && shasum -a 256 database.dump uploads.tar.gz > SHA256SUMS)
fi

chmod 600 "${TARGET_DIR}/database.dump" "${TARGET_DIR}/uploads.tar.gz" "${TARGET_DIR}/SHA256SUMS"

trap - ERR

echo "Backup written to ${TARGET_DIR}"

kept=0
while IFS= read -r dir; do
    [ -n "$dir" ] || continue
    kept=$((kept + 1))

    if [ "$kept" -gt "$RETENTION_COUNT" ]; then
        rm -rf "$dir"
        continue
    fi

    if [ -n "$(find "$dir" -maxdepth 0 -mtime +"$RETENTION_DAYS" 2>/dev/null)" ]; then
        rm -rf "$dir"
    fi
done < <(find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name 'backup-*' | sort -r)

echo "Retention applied: keep ${RETENTION_COUNT} backups / ${RETENTION_DAYS} days."
