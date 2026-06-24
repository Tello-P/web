#!/usr/bin/env bash
# Sprint 6 (I6.4): local backup script for the DocentRate database.
#
# Usage:
#   ./bin/backup.sh                    # dump to ./backups/docentrate-<timestamp>.dump
#   ./bin/backup.sh --verify           # dump + restore into a temp DB + sanity query
#   ./bin/backup.sh --out /path/to/dir # custom output directory
#
# Requires: pg_dump, pg_restore, psql (all available when docker compose is up
# with `docker compose exec database` or from a host with PostgreSQL client tools).
# The DATABASE_URL env var (or individual PG* vars) must resolve to the running DB.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"

# ── Parse args ────────────────────────────────────────────────────────────────
VERIFY=false
OUT_DIR="$PROJECT_DIR/backups"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --verify)   VERIFY=true; shift ;;
        --out)      OUT_DIR="$2"; shift 2 ;;
        *)          echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done

# ── Resolve connection from DATABASE_URL ──────────────────────────────────────
if [[ -n "${DATABASE_URL:-}" ]]; then
    # Expected format: postgresql://user:password@host:port/dbname
    DB_USER=$(echo "$DATABASE_URL" | sed -E 's|.*://([^:]+):.*|\1|')
    DB_PASS=$(echo "$DATABASE_URL" | sed -E 's|.*://[^:]+:([^@]+)@.*|\1|')
    DB_HOST=$(echo "$DATABASE_URL" | sed -E 's|.*@([^:/]+)[:/].*|\1|')
    DB_PORT=$(echo "$DATABASE_URL" | sed -E 's|.*:([0-9]+)/.*|\1|')
    DB_NAME=$(echo "$DATABASE_URL" | sed -E 's|.*/([^?]+)(\?.*)?$|\1|')
else
    DB_USER="${PGUSER:-symfony}"
    DB_PASS="${PGPASSWORD:-symfony}"
    DB_HOST="${PGHOST:-127.0.0.1}"
    DB_PORT="${PGPORT:-5432}"
    DB_NAME="${PGDATABASE:-app}"
fi

export PGPASSWORD="$DB_PASS"

TIMESTAMP=$(date +%Y%m%dT%H%M%S)
DUMP_FILE="$OUT_DIR/docentrate-$TIMESTAMP.dump"

mkdir -p "$OUT_DIR"

# ── Dump ──────────────────────────────────────────────────────────────────────
echo "Dumping $DB_NAME@$DB_HOST:$DB_PORT → $DUMP_FILE"
pg_dump \
    --host="$DB_HOST" \
    --port="$DB_PORT" \
    --username="$DB_USER" \
    --format=custom \
    --file="$DUMP_FILE" \
    "$DB_NAME"

echo "Dump complete: $(du -sh "$DUMP_FILE" | cut -f1)"

# ── Optional verify ───────────────────────────────────────────────────────────
if [[ "$VERIFY" == "true" ]]; then
    VERIFY_DB="${DB_NAME}_backup_verify_$$"
    echo "Creating verification database: $VERIFY_DB"

    psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
         --command="CREATE DATABASE \"$VERIFY_DB\";" postgres

    pg_restore \
        --host="$DB_HOST" \
        --port="$DB_PORT" \
        --username="$DB_USER" \
        --dbname="$VERIFY_DB" \
        "$DUMP_FILE"

    ROW_COUNT=$(psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
        --tuples-only --command="SELECT COUNT(*) FROM \"user\";" "$VERIFY_DB" | tr -d '[:space:]')

    echo "Sanity check — user rows in restored DB: $ROW_COUNT"

    psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
         --command="DROP DATABASE \"$VERIFY_DB\";" postgres

    echo "Verification passed: dump is restorable."
fi

echo "Backup finished: $DUMP_FILE"
