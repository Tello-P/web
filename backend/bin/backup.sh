#!/usr/bin/env bash
# Copia de seguridad de la base de datos de DocentRate.
#
#   ./bin/backup.sh                     # vuelca y cifra en ./backups/
#   ./bin/backup.sh --verify            # además restaura en una BD temporal
#   ./bin/backup.sh --out /ruta/destino # otro directorio de salida
#   ./bin/backup.sh --plain             # sin cifrar (solo para pruebas locales)
#
# El volcado se cifra con GPG simétrico usando BACKUP_PASSPHRASE. Un dump sin
# cifrar contiene la base entera —incluidos los emails institucionales, que
# son el dato personal que el resto del sistema se esfuerza en no exponer— y
# se quedaba en el mismo disco que la base, sin retención: una copia era, en
# la práctica, una segunda superficie de exposición sin ninguna de las
# defensas de la primera.
#
# Requiere: pg_dump, pg_restore, psql y gpg (salvo con --plain). El cliente
# debe ser de la misma versión que el servidor (16): uno más nuevo escribe
# parámetros que el servidor no reconoce y la restauración da error.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"

# ── Argumentos ───────────────────────────────────────────────────────────────
VERIFY=false
ENCRYPT=true
OUT_DIR="$PROJECT_DIR/backups"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --verify)   VERIFY=true; shift ;;
        --plain)    ENCRYPT=false; shift ;;
        --out)      OUT_DIR="$2"; shift 2 ;;
        *)          echo "Opción desconocida: $1" >&2; exit 1 ;;
    esac
done

# ── Conexión ─────────────────────────────────────────────────────────────────
# DATABASE_URL se parsea con PHP y no con sed: la expresión anterior partía la
# URL por ':' y '@', así que cualquier contraseña con esos caracteres —o con
# '/'— producía credenciales mal recortadas y un fallo de conexión difícil de
# leer. parse_url ya sabe hacer esto.
if [[ -n "${DATABASE_URL:-}" ]]; then
    read -r DB_USER DB_PASS DB_HOST DB_PORT DB_NAME <<<"$(
        php -r '
            $url = parse_url(getenv("DATABASE_URL"));
            printf(
                "%s %s %s %s %s",
                urldecode($url["user"] ?? "app"),
                urldecode($url["pass"] ?? ""),
                $url["host"] ?? "127.0.0.1",
                $url["port"] ?? 5432,
                ltrim(explode("?", $url["path"] ?? "/app")[0], "/")
            );
        '
    )"
else
    DB_USER="${PGUSER:-app}"
    DB_PASS="${PGPASSWORD:-}"
    DB_HOST="${PGHOST:-127.0.0.1}"
    DB_PORT="${PGPORT:-5432}"
    DB_NAME="${PGDATABASE:-docentrate}"
fi

export PGPASSWORD="$DB_PASS"

if [[ "$ENCRYPT" == "true" && -z "${BACKUP_PASSPHRASE:-}" ]]; then
    echo "ERROR: define BACKUP_PASSPHRASE para cifrar la copia, o usa --plain si de verdad quieres un volcado en claro." >&2
    exit 1
fi

TIMESTAMP=$(date +%Y%m%dT%H%M%S)
DUMP_FILE="$OUT_DIR/docentrate-$TIMESTAMP.dump"

mkdir -p "$OUT_DIR"
chmod 700 "$OUT_DIR"

# ── Volcado ──────────────────────────────────────────────────────────────────
echo "Volcando $DB_NAME@$DB_HOST:$DB_PORT → $DUMP_FILE"
umask 077
pg_dump \
    --host="$DB_HOST" \
    --port="$DB_PORT" \
    --username="$DB_USER" \
    --format=custom \
    --file="$DUMP_FILE" \
    "$DB_NAME"

echo "Volcado completo: $(du -sh "$DUMP_FILE" | cut -f1)"

# ── Verificación opcional (antes de cifrar) ──────────────────────────────────
if [[ "$VERIFY" == "true" ]]; then
    VERIFY_DB="${DB_NAME}_backup_verify_$$"
    echo "Creando base de datos de verificación: $VERIFY_DB"

    psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
         --command="CREATE DATABASE \"$VERIFY_DB\";" postgres

    trap 'psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" --command="DROP DATABASE IF EXISTS \"$VERIFY_DB\";" postgres >/dev/null 2>&1 || true' EXIT

    pg_restore \
        --host="$DB_HOST" \
        --port="$DB_PORT" \
        --username="$DB_USER" \
        --dbname="$VERIFY_DB" \
        "$DUMP_FILE"

    # app_user, no "user": la tabla se renombró y esta comprobación llevaba
    # tiempo fallando en silencio dentro de un script que decía "verificado".
    ROW_COUNT=$(psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
        --tuples-only --command='SELECT COUNT(*) FROM app_user;' "$VERIFY_DB" | tr -d '[:space:]')

    echo "Comprobación: $ROW_COUNT usuarios en la copia restaurada"

    psql --host="$DB_HOST" --port="$DB_PORT" --username="$DB_USER" \
         --command="DROP DATABASE \"$VERIFY_DB\";" postgres
    trap - EXIT

    echo "Verificación correcta: la copia se restaura."
fi

# ── Cifrado ──────────────────────────────────────────────────────────────────
if [[ "$ENCRYPT" == "true" ]]; then
    echo "Cifrando…"
    gpg --batch --yes --symmetric --cipher-algo AES256 \
        --passphrase "$BACKUP_PASSPHRASE" \
        --output "$DUMP_FILE.gpg" "$DUMP_FILE"
    shred -u "$DUMP_FILE" 2>/dev/null || rm -f "$DUMP_FILE"
    DUMP_FILE="$DUMP_FILE.gpg"
    echo "Cifrada: $DUMP_FILE"
    echo "Restaurar con: gpg --decrypt $DUMP_FILE | pg_restore --dbname=..."
fi

# ── Retención ────────────────────────────────────────────────────────────────
# Guardar copias para siempre en el mismo disco no es una política de
# retención, es acumulación. Ojo: esto NO sustituye a llevarse la copia fuera
# de la máquina (otro servidor, otro proveedor); un backup que solo vive junto
# a la base no protege del fallo que más probable es que lo destruya todo.
echo "Borrando copias de más de $RETENTION_DAYS días en $OUT_DIR"
find "$OUT_DIR" -maxdepth 1 -name 'docentrate-*.dump*' -mtime "+$RETENTION_DAYS" -print -delete

echo "Copia terminada: $DUMP_FILE"
