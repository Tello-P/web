# DocentRate

Reseñas de profesores universitarios por estudiantes con correo institucional verificado.
Profesor identificado, autor anónimo: esa asimetría justifica casi todas las reglas (RGPD, moderación, sin texto libre).

- Comportamiento funcional completo: `docs/funcionamiento.md`. Leerlo antes de tocar reglas de negocio.
- Puesta en marcha y producción: `README.md`. Plan original: `DocentRate_Build_Plan.docx` (histórico; si difiere, manda el código).
- Idioma: español en código comentado, commits, docs y UI. Identificadores en inglés.

## Stack

| Parte | Tecnología |
|---|---|
| `backend/` | PHP **8.4**, Symfony 7.4, API Platform 4.4, Doctrine ORM 3, PostgreSQL 16 + `pg_trgm` |
| Auth | JWT Lexik (15 min, en memoria) + refresh Gesdinet (cookie HttpOnly, 30 días, un solo uso) |
| `frontend/` | Vue 3 `<script setup lang="ts">`, Vite 8, Pinia, vue-router, Axios, Tailwind 4 |
| `legal/` | Borradores sin validar por jurista |
| `e2e/` | Playwright: chromium, firefox, webkit y móvil |
| CI | `.github/workflows/ci.yml`, en cada push: calidad, tests, E2E, despliegue de producción, dependencias, secretos y CodeQL |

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
npm run build    # vue-tsc + vite
npm test         # Vitest; con umbrales: npm run test:coverage
```

```bash
cd e2e && npx playwright test --project=chromium   # con API, web y Mailpit en marcha
```

- **E2E:** migrar y cargar fixtures con `APP_ENV=dev`; servir con `APP_ENV=e2e` (sin límites de frecuencia). Pasos exactos en el job `e2e` de la CI. Tras cambiar PHP: `APP_ENV=e2e php bin/console cache:clear`.
- `php -S` necesita `-d variables_order=EGPCS` para ver las variables de entorno.
- `./start.sh` arranca ambos en el host. `backend/.env` apunta a los hosts Docker `database` y `mailer`: fuera de Docker, definir `DATABASE_URL` y `MAILER_DSN` en `.env.local`.
- Tests: `APP_ENV=test` añade el sufijo `_test` al nombre de la BD.
- Usuarios de fixtures (solo dev/test): `admin@udp.test` / `admin1234`, `estudiante@udp.test` / `estudiante1234`.

## Mapa del backend

| Qué | Dónde |
|---|---|
| Endpoints y permisos | atributos `#[ApiResource]` en `src/Entity/` |
| Escritura / lógica de negocio | `src/State/*Processor.php` |
| Lectura a medida | `src/State/*Provider.php` |
| DTO de entrada/salida | `src/ApiResource/`, `src/Dto/` |
| Propiedad (editar/borrar lo propio) | `src/Security/Voter/` |
| Visibilidad en listados | `src/Doctrine/Extension/`, `ReviewRepository::publicQueryBuilder` |
| Borrado lógico | `src/Doctrine/Filter/SoftDeleteFilter.php` (solo HTTP, no consola) |
| Si una reseña cuenta en la media | `src/Service/ReviewAggregate.php` |
| Rutas fuera de `/api` (registro, contraseña, logout, health) | `src/Controller/` |

Dominio: `University → Degree → Subject`; `ProfessorSubject` une `Professor` y `Subject`; `Review` cuelga de `ProfessorSubject`.

## Reglas que no se rompen

1. El email nunca sale por la API, ni para admins. No añadirle `Groups`.
2. Reseñas sin texto libre. El único texto redactado que se publica es la réplica del docente, y la publica un admin.
3. En público, una reseña no lleva autor, fecha ni `id` interno: solo `publicId` y curso. Nada por debajo de 5 (`ProfessorSubject::MIN_PUBLIC_REVIEWS`), tampoco restando.
4. La media solo se toca pasando por `ReviewAggregate`; nada de copiar la condición en un processor.
5. Una reseña activa por usuario y `ProfessorSubject`; reemplazo a los 30 días. Hasta 5 etiquetas, solo del catálogo. Sin reseñas no se muestra nota, nunca un 0.
6. Docente, grado, asignatura o vínculo creado por `ROLE_USER` nace `pending`: solo lo ven su autor y los admins (`CatalogVisibility`). Todo lo público exige que estén aprobados los cuatro.
7. Las denuncias nunca retiran contenido automáticamente. El aviso público lo decide solo `ReportFlag`.
8. Supresión RGPD: exige identidad verificada.
9. `ROLE_ADMIN` solo se concede en BD.
10. La seguridad vive en el backend; los guards del router son solo UX.
11. Toda escritura pública lleva rate limiter. Los límites base son los de producción; los laxos, en `config/packages/dev/`.
12. Ningún secreto en ficheros versionados. `.env.dev` gana a `.env.local`.

## Trampas

- **Migraciones:** `doctrine:migrations:diff` y `schema:update` proponen borrar `uniq_report_pending_*`, `idx_professor_name_trgm` e `idx_professor_status`. No aceptarlo. Leer entera toda migración autogenerada.
- `exception_to_status` en `api_platform.yaml` sustituye los valores por defecto, no los combina.
- En un processor con DTO de entrada, `previous_data` es un clon: modificarlo no guarda nada.
- La API omite los campos `null`: en Vue, comparar con `!= null`, no `!== null`.
- Las listas de la API van de 30 en 30: usar `getAll` (`frontend/src/api/http.ts`).
- Copias de seguridad con el cliente de PostgreSQL 16, igual que el servidor.
- FK con `NO ACTION`, no `RESTRICT`: Doctrine no traduce este último a 409.
- La API solo habla `application/ld+json`; las colecciones llegan en `.member`.
- El refresh es de un solo uso: no lanzar refrescos en paralelo (`sharedRefresh` en `api/http.ts`).
- **Retirar una función** incluye código, tests, frontend, docs y `legal/`. Los fallos más graves del proyecto vinieron de no hacerlo.

## Hoja de ruta (decidida por el propietario)

1. **Que funcione:** bloqueantes técnicos, bugs, etiquetas y tests de frontend.
2. **Que sea bonito:** rediseño completo con identidad propia. No partir del morado ni de las tarjetas actuales.
3. **Lanzar:** limpieza del historial, validación jurídica, SMTP real, despliegue.

No adelantar trabajo de una fase posterior sin que lo pida.

### Decisiones para el rediseño y el piloto

- **Ningún texto libre público sin pasar por el admin.** Fuera comentarios; la réplica del docente es libre, pero la publica el admin tras hablar con él y acreditar su identidad; lo que propone un usuario no se ve hasta que lo aprueba un admin.
- Resumen y reseñas individuales públicos, los dos solo desde 5 reseñas por docente y asignatura. Sin autor, alias ni fecha: solo el curso. En público, `publicId`; el `id` (UUID v7) revela la hora.
- Todo contenido denunciado lleva un aviso público automático («Alguien ha denunciado este contenido. Puede contener errores.») hasta que se resuelve. No oculta nada. Tras desestimar una denuncia, las nuevas no lo reactivan solas durante 30 días.
- 3 notas y 10 preguntas. Reseñar solo en la propia universidad.
- Fichas de docentes con `noindex`.
- Diseño: «Expediente claro» + «cada punto es un estudiante». Sin rojo/verde sobre personas, rankings, fotos ni emojis.
- Dirige `diseno-web-unico`; no usar `design-elevation`.
- Piloto de estudiantes en 1-2 grados de una universidad.

## Estado (22-12-2026)

- **Servidor nuevo: hecho.** 235 tests PHPUnit.
- **Diseño nuevo: propuesto,** pendiente del visto bueno del propietario. Componentes y pantallas de muestra en `/_diseno` (solo `npm run dev`). Reglas en la skill `docentrate-diseno`.
- **Vistas reales: sin migrar.** Siguen usando la API antigua, así que la web y los E2E fallan hasta migrarlas.

### Bloquea el lanzamiento

- [ ] **Validación jurídica** de `legal/`, incluida la LIA. Preguntar también si se aplica el art. 20.4 de la Ley de Consumidores (reseñas de los últimos 30 días, derecho de respuesta).
- [ ] Limpiar `APP_SECRET` y `JWT_PASSPHRASE` antiguos del historial (repositorio **público**) con `git filter-repo`. Exige push forzado: pedir permiso expreso antes.
- [ ] SMTP real sin probar.

### Pendiente

- [ ] Migrar las vistas al diseño y a la API nuevos, y adaptar los E2E.
- [ ] Páginas nuevas: «Mis reseñas», «Para docentes», cómo calculamos, cómo moderamos, normas, contacto y textos legales.
- [ ] Pantallas de administración: dominios, propuestas pendientes, réplicas, reseñas por docente y suspender cuentas.
- [ ] `noindex` en las fichas, título por pestaña, borrador de reseña y vista previa neutra al compartir.
- [ ] Al pasar de 5 a 6 reseñas se puede deducir cuál es la nueva. Se evitaría publicando por tandas.
- [ ] Revisar las etiquetas sembradas por `Version20260623082657`: sin acentos y repiten preguntas del formulario.

## Skills

### Usar (ya disponibles en la cuenta)

| Skill | Cuándo |
|---|---|
| `logic` | Processors, agregados, moderación |
| `code-review`, `security-review` | Antes de fusionar; la segunda, siempre que toque auth, permisos o RGPD |
| `testing-web-apps` | Ampliar E2E y revisar responsive |
| `docentrate-diseno` | Cualquier pantalla: identidad, tokens, reglas y componentes de este proyecto |
| `diseno-web-unico` | Dirección de arte, junto con la anterior |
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

1. PHPUnit, PHPStan, cs-fixer, Vitest, `npm run build` y los E2E afectados en verde. Revisar la CI tras el push.
2. Test nuevo por cada bug o regla.
3. Actualizar `docs/funcionamiento.md`, `legal/` y la sección Estado si cambia el comportamiento.
