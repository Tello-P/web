#!/bin/sh
# Arranque de desarrollo (compose.override.yaml): deja la API lista con datos de
# prueba. Se puede repetir: solo hace lo que falte.
set -eu
cd /srv/app

if [ ! -f .env.local ]; then
    echo "Creando secretos locales…"
    aleatorio() { head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n'; }
    printf 'APP_SECRET=%s\nJWT_PASSPHRASE=%s\n' "$(aleatorio)" "$(aleatorio)" > .env.local
fi

echo "Instalando dependencias…"
composer install --no-interaction --prefer-dist --no-progress --quiet

php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction --quiet
php bin/console doctrine:migrations:migrate --no-interaction --quiet

if [ "$(php -r '
    $db = parse_url(getenv("DATABASE_URL"));
    $pdo = new PDO(sprintf("pgsql:host=%s;port=%d;dbname=%s", $db["host"], $db["port"], ltrim($db["path"], "/")), urldecode($db["user"]), urldecode($db["pass"]));
    echo $pdo->query("SELECT COUNT(*) FROM app_user")->fetchColumn();
')" = 0 ]; then
    echo "Cargando datos de prueba…"
    php bin/console doctrine:fixtures:load --no-interaction --quiet
fi
# Añade solo lo que falte: una base ya creada recibe los datos nuevos.
php bin/console app:demo:load --quiet || echo "Sin datos de demostración: faltan la universidad o las cuentas de prueba."

# php-fpm corre como www-data; y lo creado aquí debe ser de quien tiene el
# repositorio, no de root, o en Linux no podría ni borrarlo.
chown -R www-data:www-data var
chown -R "$(stat -c %u:%g composer.json)" .env.local config/jwt vendor public/bundles 2>/dev/null || true
chmod 644 .env.local config/jwt/*.pem

echo
echo "  DocentRate lista"
echo "    Web:     http://localhost:5173"
echo "    Correos: http://localhost:8025"
echo "    Admin:      admin@udp.test / admin1234"
echo "    Estudiante: estudiante@udp.test / estudiante1234"
echo
exec php-fpm
