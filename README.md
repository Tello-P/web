# DocentRate

Reseñas de profesores universitarios por estudiantes verificados. API en Symfony 7 con API Platform,
frontend en Vue 3 + Vite, PostgreSQL.

## Puesta en marcha

### 1. Secretos locales

El repositorio no contiene secretos: `backend/.env` deja `APP_SECRET` y `JWT_PASSPHRASE` vacíos a
propósito. Cada entorno genera los suyos en `backend/.env.local`, que está ignorado por git:

```bash
cd backend
cat > .env.local <<EOF
APP_SECRET=$(openssl rand -hex 32)
JWT_PASSPHRASE=$(openssl rand -hex 32)
EOF
chmod 600 .env.local
```

### 2. Claves JWT

Se firman con un par de claves propio de cada entorno, cifrado con la passphrase anterior:

```bash
php bin/console lexik:jwt:generate-keypair
```

### 3. Base de datos y datos de prueba

```bash
docker compose up -d database
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load    # solo dev/test; aborta en cualquier otro entorno
```

Las fixtures crean `admin@udp.test` / `admin1234` (administrador) y `estudiante@udp.test` /
`estudiante1234`. Son deliberadamente triviales y solo existen en desarrollo.

### 4. Arrancar

```bash
./start.sh          # API en :8080 y frontend en :5173
```

Los correos de verificación y recuperación se envían al Mailpit del compose
(`docker compose up -d mailer`, bandeja en http://localhost:8025). Con `MAILER_DSN=null://null`
nadie puede activar su cuenta, porque el alta exige abrir el enlace del correo.

## Comprobaciones

```bash
cd backend
vendor/bin/phpunit                              # suite completa
vendor/bin/phpstan analyse --memory-limit=1G    # nivel 8
vendor/bin/php-cs-fixer fix --dry-run --diff    # estilo
php bin/console app:professors:recalculate-aggregates          # detecta agregados descuadrados
php bin/console app:professors:recalculate-aggregates --fix    # y los corrige
```

## Producción

```bash
cd backend
docker compose -f compose.yaml -f compose.prod.yaml up -d
```

Requisitos, no opcionales:

- Certificados TLS en `backend/docker/nginx/certs`. La cookie del refresh token es `Secure`: sobre
  HTTP plano la sesión se rompe en el primer refresco.
- `DB_PASS`, `APP_SECRET`, `JWT_PASSPHRASE`, `MAILER_DSN`, `FRONTEND_BASE_URL`, `CORS_ALLOW_ORIGIN` y
  `DEFAULT_URI` definidos en el entorno o en `.env.prod.local`.
- `ADMIN_EMAIL` (opcional, recomendado): recibe un aviso con cada solicitud de derechos o de réplica,
  que tienen plazo. Vacío no avisa a nadie: solo aparecen en la web.
- No cambiar `APP_SECRET` sin motivo: firma los bloqueos que impiden volver a proponer a un docente
  suprimido, y con otro valor dejan de funcionar.
- Frontend compilado (`npm run build`) servido con `frontend/nginx.conf`, que lleva su CSP y sus
  cabeceras; hay que sustituir `API_ORIGIN` por el origen real de la API.
- Copias de seguridad con `bin/backup.sh` y `BACKUP_PASSPHRASE` definida, llevándose el fichero
  cifrado fuera de la máquina.

## Documentación

- [`docs/funcionamiento.md`](docs/funcionamiento.md) — cómo funciona la aplicación: qué puede hacer
  cada tipo de usuario, qué implica cada acción y qué no puede hacer nadie. Empieza por aquí.
- `legal/` — política de privacidad, moderación, SLA de derechos y LIA. Todos en borrador: describen
  con precisión lo que hace el sistema, pero necesitan validación jurídica antes de publicarse.
- `DocentRate_Build_Plan.docx` — plan de construcción por sprints.
