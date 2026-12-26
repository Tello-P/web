# DocentRate

Reseñas de profesores universitarios por estudiantes verificados. API en Symfony 7 con API Platform,
frontend en Vue 3 + Vite, PostgreSQL.

## Probar la web en tu ordenador

Hace falta [Docker Desktop](https://www.docker.com/products/docker-desktop/) (o Docker con Compose en Linux)
y nada más.

```bash
cd backend
docker compose up
```

La primera vez tarda unos minutos: descarga, crea los secretos locales, prepara la base de datos y carga
datos inventados. Cuando salga «DocentRate lista», abre http://localhost:5173.

| Qué | Dónde |
|---|---|
| Web | http://localhost:5173 |
| Correos que envía la web (no salen de tu ordenador) | http://localhost:8025 |
| Administración | `admin@udp.test` / `admin1234` |
| Estudiante | `estudiante@udp.test` / `estudiante1234` |

- **Registrarte:** con cualquier correo `@udp.test`; el enlace llega a la bandeja de arriba.
- **Parar:** `Ctrl+C`. Los datos se conservan.
- **Empezar de cero:** `docker compose down -v` y otra vez `docker compose up`.

Los secretos se crean en `backend/.env.local`, ignorado por git. Las cuentas y los datos de prueba solo
existen en desarrollo.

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
