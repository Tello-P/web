# DocentRate

Reseñas de profesores universitarios por estudiantes con correo institucional verificado.
Profesor identificado, autor bajo alias: esa asimetría justifica casi todas las reglas (RGPD, moderación, sin texto libre).

- Comportamiento funcional completo: `docs/funcionamiento.md`. Leerlo antes de tocar reglas de negocio.
- Puesta en marcha y producción: `README.md`. Plan original: `DocentRate_Build_Plan.docx` (histórico; si difiere, manda el código).
- Idioma: español en código comentado, commits, docs y UI. Identificadores en inglés.

## Stack

| Parte | Tecnología |
|---|---|
| `backend/` | PHP **8.4**, Symfony 7.4, API Platform 4.3, Doctrine ORM 3, PostgreSQL 16 + `pg_trgm` |
| Auth | JWT Lexik (15 min, en memoria) + refresh Gesdinet (cookie HttpOnly, 30 días, un solo uso) |
| `frontend/` | Vue 3 `<script setup lang="ts">`, Vite 8, Pinia, vue-router, Axios, Tailwind 4 |
| `legal/` | Borradores sin validar por jurista |
| CI | `.github/workflows/ci.yml`: solo backend |

## Comandos

```bash
cd backend
composer install
php bin/console lexik:jwt:generate-keypair --skip-if-exists
php bin/console doctrine:migrations:migrate -n
vendor/bin/phpunit                                    # una clase: --filter ReviewWriteApiTest
vendor/bin/phpstan analyse --memory-limit=1G          # nivel 8; requiere caché dev: APP_ENV=dev bin/console cache:warmup
vendor/bin/php-cs-fixer fix --dry-run --diff
php bin/console app:professors:recalculate-aggregates # --fix corrige
```

```bash
cd frontend
npm ci
npm run dev      # :5173, API en :8080
npm run build    # vue-tsc + vite: es la única comprobación del frontend
```

- `./start.sh` arranca ambos en el host. `backend/.env` apunta a los hosts Docker `database` y `mailer`: fuera de Docker, definir `DATABASE_URL` y `MAILER_DSN` en `.env.local`.
- Tests: `APP_ENV=test` añade el sufijo `_test` al nombre de la BD. La BD necesita `CREATE EXTENSION pg_trgm` **antes** de migrar.
- Usuarios de fixtures (solo dev/test): `admin@udp.test` / `admin1234`, `estudiante@udp.test` / `estudiante1234`.

## Mapa del backend

| Qué | Dónde |
|---|---|
| Endpoints y permisos | atributos `#[ApiResource]` en `src/Entity/` |
| Escritura / lógica de negocio | `src/State/*Processor.php` |
| Lectura a medida | `src/State/*Provider.php` |
| DTO de entrada/salida | `src/ApiResource/`, `src/Dto/` |
| Propiedad (editar/borrar lo propio) | `src/Security/Voter/` |
| Visibilidad en listados | `src/Doctrine/Extension/`, `ReviewRepository::visibleQueryBuilder` |
| Borrado lógico | `src/Doctrine/Filter/SoftDeleteFilter.php` (solo HTTP, no consola) |
| Si una reseña cuenta en la media | `src/Service/ReviewAggregate.php` |
| Rutas fuera de `/api` (registro, contraseña, logout, health) | `src/Controller/` |

Dominio: `University → Degree → Subject`; `ProfessorSubject` une `Professor` y `Subject`; `Review` cuelga de `ProfessorSubject`.

## Reglas que no se rompen

1. El email nunca sale por la API, ni para admins. No añadirle `Groups`.
2. Reseñas sin texto libre. El único texto libre público es `ReviewComment`.
3. Fechas públicas de reseñas truncadas a día.
4. La media solo se toca pasando por `ReviewAggregate`; nada de copiar la condición en un processor.
5. Una reseña por usuario y `ProfessorSubject`; reemplazo a los 30 días.
6. Profesor creado por `ROLE_USER` nace `pending`; solo un admin lo publica.
7. Las denuncias nunca retiran contenido automáticamente.
8. Supresión RGPD: exige identidad verificada.
9. `ROLE_ADMIN` solo se concede en BD.
10. La seguridad vive en el backend; los guards del router son solo UX.
11. Toda escritura pública lleva rate limiter. Los límites base son los de producción; los laxos, en `config/packages/dev/`.
12. Ningún secreto en ficheros versionados. `.env.dev` gana a `.env.local`.

## Trampas

- **Migraciones:** `doctrine:migrations:diff` y `schema:update` proponen borrar los índices parciales `uniq_report_pending_*`. No aceptarlo: impiden denuncias duplicadas. Leer entera toda migración autogenerada.
- `exception_to_status` en `api_platform.yaml` sustituye los valores por defecto, no los combina.
- FK con `NO ACTION`, no `RESTRICT`: Doctrine no traduce este último a 409.
- La API solo habla `application/ld+json`; las colecciones llegan en `.member`.
- El refresh es de un solo uso: no lanzar refrescos en paralelo (`sharedRefresh` en `api/http.ts`).
- **Retirar una función** incluye código, tests, frontend, docs y `legal/`. Los fallos más graves del proyecto vinieron de no hacerlo.

## Hoja de ruta (decidida por el propietario)

1. **Que funcione:** bloqueantes técnicos, bugs, etiquetas y tests de frontend.
2. **Que sea bonito:** rediseño completo con identidad propia. No partir del morado ni de las tarjetas actuales.
3. **Lanzar:** limpieza del historial, validación jurídica, SMTP real, despliegue.

No adelantar trabajo de una fase posterior sin que lo pida.

## Estado (22-12-2026, commit `d7b99ea`)

Comprobado con PHP 8.4 y `pg_trgm` creada a mano: 117 tests, PHPStan y php-cs-fixer en verde.

### Bloqueantes

- [ ] **CI en rojo** (`docs/funcionamiento.md` §10.3 dice lo contrario). Dos causas:
  - `composer.lock` exige PHP ≥ 8.4.1; CI y `docker/php/Dockerfile` usan 8.3. `composer install` falla. Corregir también `"php": ">=8.2"` en `composer.json`.
  - `Version20260618101940` usa `gin_trgm_ops`, pero la extensión no se crea hasta `Version20260812200000`: migrar desde cero falla sin `docker/init-pgtrgm.sql`.
- [ ] **`npm run build` falla** (TypeScript):
  - `ModerationQueueView.vue:65`: `act()` no admite `'dismiss'`.
  - `ProfessorDetailView.vue:272`: `scoreColor` sin usar.
- [ ] **Dependencias vulnerables:** 108 avisos en 24 paquetes Composer; 8 en npm (1 crítico, Vite).
- [ ] **LIA y textos legales** sin validar. Impide abrir al público.

### Bugs reproducidos con test temporal

- [ ] Borrar una reseña propia y volver a reseñar devuelve siempre 409: `uniq_user_professor_subject` incluye las filas con `deleted_at`.
- [ ] Editar una reseña oculta altera la media: `ReviewProcessor::update()` aplica el delta sin consultar `ReviewAggregate::counts()`. Nota 8, ocultar, editar a 1: suma −7 con 0 reseñas.

### Detectado leyendo el código, sin ejecutar

- [ ] `frontend/nginx.conf`: los `add_header` de `/assets/` y `/index.html` anulan los heredados, así que `index.html` se sirve sin CSP ni cabeceras de seguridad.

### Pendiente

- [ ] El repositorio sigue **público**: limpiar `APP_SECRET` y `JWT_PASSPHRASE` antiguos del historial con `git filter-repo`. Exige push forzado: pedir permiso expreso antes de ejecutarlo.
- [ ] Sin tests ni CI de frontend.
- [ ] SMTP real sin probar.
- [ ] **Reenganchar `ReviewTag`** a `Review`: relación N-N, `ReviewInput`/`ReviewOutput`, formulario, ficha y tests. Solo etiquetas del catálogo, nunca texto libre.
- [ ] `isClaimed` sin uso: decidir si se implementa la reclamación de ficha o se retira.
- [ ] Sin derecho de réplica del profesor.
- [ ] Restos de plantilla: `HelloWorld.vue`, `hero.png`, `vite.svg`, `vue.svg`, `frontend/README.md`, `<title>frontend</title>`, `lang="en"`.
- [ ] Vistas a dividir: `ProfessorDetailView.vue` (1103 líneas), `ContributeView.vue` (581), `CatalogView.vue` (561).

## Skills

### Usar (ya disponibles en la cuenta)

| Skill | Cuándo |
|---|---|
| `logic` | Processors, agregados, moderación |
| `code-review`, `security-review` | Antes de fusionar; la segunda, siempre que toque auth, permisos o RGPD |
| `testing-web-apps` | E2E y responsive; el frontend no tiene tests |
| `diseno-web-unico` | Fase 2: rediseño completo |
| `design-skills:accessibility-audit` | Formularios, ficha de profesor, contraste |
| `design-skills:ux-writing` | Errores, estados vacíos, textos de moderación |

### Crear en `.claude/skills/`

| Skill | Contenido |
|---|---|
| `verificar` | Preparar BD con `pg_trgm` y pasar PHPUnit, PHPStan, cs-fixer y build del frontend |
| `migracion-doctrine` | Generar, revisar contra los índices parciales y probar desde cero y hacia atrás |
| `retirar-funcion` | Lista de cierre: código, tests, frontend, docs, `legal/` |
| `endpoint-api` | Patrón DTO + Processor + `security` + rate limiter + test 401/403/422 |
| `revision-rgpd` | Contrastar cada cambio de datos personales con `legal/` y las reglas de arriba |

## Al terminar un cambio

1. PHPUnit, PHPStan, cs-fixer y `npm run build` en verde.
2. Test nuevo por cada bug o regla.
3. Actualizar `docs/funcionamiento.md`, `legal/` y la sección Estado si cambia el comportamiento.
