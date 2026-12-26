# Cómo funciona DocentRate

Documento de referencia del comportamiento real del sistema: qué puede hacer cada tipo de usuario,
qué implica cada acción una vez ejecutada, y qué no puede hacer nadie. Está escrito a partir del
código, no del plan de producto; cuando algo suene a limitación arbitraria, suele haber una razón
explicada en el comentario del fichero correspondiente.

_Actualizado a 22 de diciembre de 2026._

---

## 1. Qué es la aplicación

Estudiantes universitarios verificados publican valoraciones de profesores en asignaturas concretas.
Las valoraciones son **públicas y nominales**: identifican al profesor con nombre y apellidos. Del
autor, en cambio, no se publica nada: ni alias, ni identificador, ni cuándo escribió.

Esa asimetría —profesor identificado, autor anónimo— es la que define casi todas las reglas del
sistema. La persona reseñada no eligió estar aquí, así que el diseño intenta compensar: quien publica
tiene que ser un estudiante con correo institucional verificado, no puede reseñar dos veces lo mismo,
el formulario no admite prosa libre, y hay circuitos de denuncia, moderación y ejercicio de derechos.

**Piezas del catálogo**, de más general a más concreto:

```
Universidad  →  Grado  →  Asignatura
                              ↓
             Profesor ←→ ProfesorAsignatura  ←  Reseña
```

Un profesor no se asocia directamente a una asignatura: existe una entidad intermedia
(`ProfessorSubject`) que representa "este profesor imparte esta asignatura". **Las reseñas cuelgan de
esa pareja**, no del profesor a secas: se valora a alguien *dando una asignatura concreta*, que es la
unidad sobre la que un estudiante puede opinar con conocimiento.

---

## 2. Los cinco tipos de usuario

| Tipo | Cómo se llega a serlo | En una frase |
|---|---|---|
| **Visitante** | Sin cuenta | Solo lee lo que ya está publicado y aprobado |
| **Registrado sin verificar** | Tras el alta, antes de abrir el correo | No puede ni iniciar sesión |
| **Estudiante** (`ROLE_USER`) | Verificando el correo institucional | Publica, edita lo suyo, denuncia |
| **Administrador** (`ROLE_ADMIN`) | Asignado a mano en base de datos | Modera, resuelve denuncias y derechos |
| **Suspendido / dado de baja** | Baneo por un admin, o baja voluntaria | No entra; su contenido deja de contar |

No hay registro de administradores ni forma de escalar privilegios desde la aplicación: `ROLE_ADMIN`
solo se concede editando la fila del usuario en la base de datos. Es deliberado — un endpoint para
crear administradores sería el objetivo más valioso de todo el sistema.

---

## 3. Visitante (sin cuenta)

### Puede

| Acción | Endpoint | Qué ve exactamente |
|---|---|---|
| Buscar profesores | `GET /api/professors/search?q=` (nombre, asignatura o universidad) o `?name=` (solo nombre) | Búsqueda tolerante a erratas y acentos (índice trigram). Solo aprobados; con sesión, también las propias propuestas pendientes. Los nombres de grado y asignatura siguen la misma regla |
| Listar y filtrar profesores | `GET /api/professors` | **Solo los aprobados** (`published`) |
| Ver la ficha de un profesor | `GET /api/professors/{id}` | Solo si está aprobado. `rating` es su nota pública, o nada si aún no la tiene |
| Ver el resumen de un profesor | `GET /api/professors/{id}/summary` | Cifras generales y por asignatura (ver 3.1) |
| Leer reseñas | `GET /api/reviews?professor=` o `?professorSubject=` | El filtro es obligatorio y hay un máximo de 100 por página. Primero las más útiles; con `sort=recent`, los cursos más recientes |
| Consultar el catálogo | `GET /api/universities`, `/degrees`, `/subjects`, `/professor_subjects` | Solo lo publicado, y solo si también lo está aquello de lo que cuelga |
| Denunciar | `POST /api/reports` | Formulario público, sin cuenta (ver 5.5) |
| Ejercer derechos sobre sus datos | `POST /api/data_requests` | Formulario público, sin cuenta |
| Registrarse, entrar, recuperar contraseña | `/register`, `/login`, `/password/reset-request` | — |

### 3.1 Cuándo se ve una reseña y cuándo se avisa

Una reseña cuenta si está publicada (no oculta por moderación), no está borrada y su autor no está
suspendido. Es pública si, además, están aprobados su profesor, la asignatura, el grado y el vínculo.

**La media se calcula y se enseña desde la primera reseña.** Con menos de 5
(`ProfessorSubject::FEW_REVIEWS`) la web avisa de que es poco fiable, y no oculta nada. Sin ninguna no hay
nota, nunca un 0.

**El resumen** (`GET /api/professors/{id}/summary`) da, por asignatura, la media y el reparto de cada nota,
los síes y noes de cada pregunta, la asistencia, las etiquetas y los cursos. Las cifras generales
(`overall`) y la nota del listado y del buscador (`rating`) suman todas las asignaturas publicadas.

**Las reseñas sueltas** salen con las notas, las respuestas contestadas, el curso, las etiquetas y cuántos
«Útil» tienen. Con sesión se añade si es propia y si se ha marcado. Nunca llevan autor, alias ni fecha.

- Se identifican por `publicId`, un UUID v4 aleatorio. El `id` interno es un UUID v7, que lleva dentro la hora
  exacta de creación: solo lo ven el autor y los administradores.
- Se ordenan por los «Útil» del último año, luego por curso y, en caso de empate, por `publicId`. Nunca por
  fecha.
- Pedir una que no es pública devuelve el mismo 404 que una inventada, también al marcarla o denunciarla.

**Aviso de denuncia.** El resumen, cada una de sus asignaturas y cada reseña llevan `reported`: `true`
mientras haya una denuncia pendiente. No oculta nada ni cambia ninguna cifra.

### No puede

- **Ver usuarios.** `GET /api/users` y la ficha de cada uno son solo para administradores (y la
  propia, para el interesado).
- **Abrir un docente que no esté publicado**, ni siquiera con el enlace directo. Oculto, rechazado,
  suprimido, pendiente o inexistente: siempre el mismo 404.
- **Saber que algo está pendiente de aprobar.** Ni en listados, ni por enlace, ni en la búsqueda, ni
  en un mensaje de error.
- **Ver qué dominios de correo dan acceso** (`/api/university_domains`, solo administración).
- **Saber quién escribió una reseña, ni cuándo**.
- Escribir en público. Lo único que puede enviar son denuncias y solicitudes, que son privadas.

---

## 4. Alta y verificación

### `POST /register` → `POST /verify-email`

1. Se comprueba que **el dominio del correo pertenece a una universidad registrada**. Un `@gmail.com`
   se rechaza con 422. Cada universidad puede tener varios dominios (`UniversityDomain`), de tres
   tipos: `student` y `alumni` se registran; `staff` no, y el 422 remite a la página «Para docentes».
   La respuesta depende **solo del dominio**, nunca de si ese correo tiene cuenta. Este es el filtro del que dependen todos los demás: sin él, las cuentas son
   ilimitadas y gratuitas, y "una reseña por usuario" deja de significar nada.
2. La contraseña debe tener **12 caracteres como mínimo** y se rechaza si aparece en filtraciones
   públicas conocidas.
3. La cuenta se crea **sin verificar** y se envía un enlace de un solo uso, válido **24 horas**.
4. Hasta abrirlo, el login falla con "La cuenta todavía no ha sido verificada". No es una
   advertencia: la sesión no se abre.

**Implicaciones prácticas**

- Sin servidor de correo configurado, **nadie puede activar su cuenta**. Es un fallo ruidoso a
  propósito: la alternativa —dar por buenas las cuentas sin verificar— es exactamente lo que hacía
  antes el sistema, y convertía el requisito de "estudiante verificado" en decorativo.
- Solo se piden correo y contraseña: **no hay alias**. La universidad de la cuenta sale del dominio y
  no se puede cambiar.
- El correo se guarda en minúsculas: `Ana@uni.es` y `ana@uni.es` son la misma cuenta.
- **Registrarse con un correo que ya tiene cuenta** responde lo mismo que un alta normal y avisa solo a
  ese buzón: la web no revela quién está registrado.
- **Si la cuenta seguía sin verificar**, se rehace con los datos nuevos y se envía otro enlace; el
  anterior deja de valer.
- Límite: 30 registros por IP cada 10 minutos. Es holgado porque un campus entero comparte la IP.

### Recuperación de contraseña

`POST /password/reset-request` responde **204 siempre**, exista la cuenta o no. Distinguir los dos
casos convertiría el endpoint en un comprobador de qué correos están registrados en un sitio de
reseñas anónimas, que es justo el dato que el resto del sistema protege. El token del enlace dura
**una hora** y solo sirve una vez.

---

## 5. Estudiante verificado (`ROLE_USER`)

### 5.1 Publicar una reseña

`POST /api/reviews` con la pareja profesor-asignatura, tres puntuaciones **obligatorias** de 1 a 10
—global, dificultad y carga de trabajo—, el curso en que se cursó (el actual o los 5 anteriores; empieza en
septiembre) y la declaración de haber cursado esa asignatura con ese profesor (`attested`). Son
**opcionales** la asistencia (imprescindible, cuenta para nota u opcional) y 10 preguntas de sí o no. Lo que
no se contesta queda sin contestar: nunca se toma por un «no». Si los fallos restan solo se admite cuando el
examen es tipo test.

**Solo se puede reseñar en la propia universidad** (403 si no). Un profesor oculto o rechazado no admite
reseñas nuevas (404).

**El formulario no admite texto libre.** No es un descuido: convertir la opinión en casillas reduce
drásticamente lo que se puede difamar, y a la vez hace las reseñas comparables y agregables.

**Etiquetas (opcional).** Hasta **5** por reseña, elegidas del catálogo que mantienen los
administradores (`GET /api/review_tags`); nunca texto escrito por el usuario. Una etiqueta inexistente,
repetida o de más devuelve 422 y no guarda nada. Se envían como IRI en `tags`, y la respuesta pública
da solo `id` y `name`. Al editar, la lista enviada **sustituye** a la anterior; si no se envía, la
reseña se queda sin etiquetas, igual que cualquier otra respuesta opcional omitida.

Qué implica publicar:

- Entra **inmediatamente** en las cifras y se ve en la ficha. No hay revisión previa de
  reseñas: la moderación es posterior y por denuncia.
- **No se publica nada de su autor**, ni siquiera un alias que permita juntar sus reseñas. La vinculación
  existe por dentro: hace falta para que cada uno gestione las suyas y para moderar.
- Tampoco se publica la fecha, solo el curso. El autor ve en sus reseñas el día de la última edición, sin
  hora.
- Solo **una reseña por usuario, profesor y asignatura**, garantizado por un índice único en base de
  datos, no solo por una comprobación en código.

**Reseñar de nuevo la misma pareja** devuelve 409 con el `reviewId` de la que ya existe, para
editarla desde «Mis reseñas». Pasados **30 días**, un
nuevo envío reemplaza la anterior en lugar de fallar.

**Editar** (`PUT`) está permitido siempre sobre la propia reseña, pero consume el mismo límite de
frecuencia que crear (10 escrituras por hora). Sin ese límite, editar era la puerta trasera del
enfriamiento: se podía subir y bajar la nota de un profesor tantas veces como se quisiera.

**Si se retira la ficha, el grado, la asignatura o el vínculo**, la reseña sigue en «Mis reseñas» como
«Eliminada», con qué se retiró (`availability`). Se puede borrar pero no editar (409). De un docente nunca se
dice por qué.

**Borrar** (`DELETE`) es un borrado lógico: la reseña desaparece de las lecturas públicas y su nota
sale de la media, pero la fila permanece para que el histórico de moderación siga teniendo sentido.
Después se puede publicar otra reseña de la misma pareja, salvo que la borrada estuviera oculta por
moderación: sería la forma de saltársela.

**Mis reseñas**: `GET /api/me/reviews` devuelve las propias, también las que la moderación haya ocultado, con
su `status`.

### 5.2 Marcar una reseña como útil

`POST /api/reviews/{publicId}/like` funciona como interruptor: la primera llamada marca, la segunda
desmarca. Un usuario cuenta una sola vez por reseña, y no hay forma de listar quién ha marcado qué. Las
reseñas se ordenan por los «Útil» **del último año**, no históricos: una de hace cinco años no debe
encabezar la lista para siempre por los que acumuló en su momento.

### 5.3 Sin comentarios

No existen: ningún usuario puede publicar texto propio.

### 5.4 Ampliar el catálogo

| Acción | Quién puede editarlo después |
|---|---|
| Crear un grado (`POST /api/degrees`) | Su creador, mientras siga pendiente, y los administradores |
| Crear una asignatura (`POST /api/subjects`) | Su creador, mientras siga pendiente, y los administradores |
| Crear un profesor (`POST /api/professors`) | Solo administradores |
| Asociar profesor y asignatura (`POST /api/professor_subjects`) | — |
| Crear una universidad | **Nadie salvo administradores** |

**Todo lo que crea un estudiante nace pendiente**: docente, grado, asignatura y vínculo. Hasta que un
administrador lo aprueba **solo lo ven él y los administradores**. Para los demás no existe: no sale en
listados ni en la búsqueda, su enlace da 404 y usar su IRI en otra petición falla igual que con una
inventada. Su autor sí puede seguir construyendo encima (asignaturas, vínculos, reseñas) mientras
espera. Lo que crea un administrador nace publicado.

Al aprobar o rechazar una propuesta, **su autor recibe un correo**. Rechazada, deja de verla él también.

Una vez aprobado, su autor ya no puede editarlo: sería publicar un texto que nadie ha revisado.

Proponer algo que no se puede añadir da un **409 que no explica por qué**: el mismo si ya existe, si
está pendiente, si se rechazó o si el docente pidió su supresión.

### 5.5 Denunciar

`POST /api/reports`, **con o sin cuenta**, sobre un **docente, una asignatura, un grado o una reseña**
—exactamente uno, garantizado por un `CHECK` en base de datos además de por la validación—. Solo se
puede denunciar lo que es público; lo demás da 404. La reseña se indica por su `publicId`.

| Motivo | `reason` | Exige |
|---|---|---|
| Dato incorrecto | `wrong_data` | — |
| Contenido inapropiado | `inappropriate` | — |
| Contenido ilegal | `illegal` | Explicación y correo de contacto |
| Otro | `other` | Explicación |

La explicación (máximo 1000 caracteres) y el correo son **privados**. La explicación solo la lee un
administrador; el correo no sale por la API ni para él, y sirve para dos avisos automáticos: el acuse y
la decisión.

Contra el abuso: 5 denuncias por IP cada 10 minutos, campo trampa para bots (reciben la misma respuesta
y no se guarda nada), 5 acuses al día por destinatario y, con cuenta, **no se puede denunciar dos veces
lo mismo mientras la primera siga pendiente** (índice único parcial en base de datos).

**Aviso público automático.** Mientras un contenido visible tenga una denuncia pendiente, la API lo
devuelve con `reported: true` y la web avisa de que puede contener errores. Desaparece al resolverla.

- No oculta nada ni cambia la nota, y nunca dice quién denunció, cuándo, cuántas veces ni por qué.
- Si un administrador **desestimó** una denuncia de ese contenido hace menos de 30 días, las nuevas
  entran en la cola pero no reactivan el aviso.
- Lo decide un único servicio, `ReportFlag`.

Denunciar **no retira nada por sí solo**: no existe la retirada automática por acumulación, que sería un
mecanismo de censura colectiva contra un profesor incómodo.

### 5.6 Gestionar la cuenta

| Acción | Detalle |
|---|---|
| Cambiar la contraseña | `POST /password/change`, **exige la contraseña actual** aunque haya sesión abierta |
| Descargar sus datos | `POST /api/me/export`: todo lo unido a la cuenta, también las reseñas borradas. **Exige la contraseña** |
| Otra petición sobre sus datos | `POST /api/data_requests` con `subject: account` (ver 6.5) |
| Darse de baja | `DELETE /api/users/{id}`, solo la propia |

**Qué implica darse de baja**, exactamente:

- Sus reseñas se borran lógicamente y **salen de las medias** de los profesores.
- El registro de usuario se **anonimiza**: el correo se sustituye por un valor derivado del
  identificador, se borran la universidad y el contacto que dejó en sus denuncias, y la contraseña
  queda inutilizable.
- Las sesiones abiertas se invalidan de inmediato.
- La fila **no se borra físicamente**, porque denuncias y decisiones de moderación la referencian:
  eliminarla dejaría sin explicación por qué se retiró un contenido.
- **Es irreversible**. Con el mismo correo se puede crear otra cuenta, que empieza de cero.

### No puede

- Ver el correo de nadie, ni siquiera de quien le denuncia o a quien denuncia.
- Editar o borrar reseñas ajenas.
- Cambiar el estado de un profesor, aprobar nada, ni resolver denuncias.
- Ver la lista completa de usuarios, ni las denuncias, ni las solicitudes de derechos.
- Falsear su reseña: los campos de estado y agregados están marcados como no escribibles, así que
  enviar `"status": "published"` en un `POST` no tiene ningún efecto.
- Reseñar dos veces a la misma pareja, saltarse el enfriamiento o marcar «Útil» dos veces.

---

## 6. Administrador (`ROLE_ADMIN`)

Todo lo del estudiante, más:

### 6.1 La cola de moderación

`GET /api/admin/moderation` devuelve, **en este orden**:

1. Lo que tiene denuncias pendientes: docentes, reseñas, asignaturas y grados.
2. Picos de reseñas (`spike`): docentes con **10 o más reseñas en 24 horas**. Es solo un aviso, no
   oculta nada y desaparece solo.
3. Lo propuesto por usuarios y sin aprobar: grados, asignaturas, docentes y vínculos.

Cada elemento lleva dónde encaja (`context`), sus denuncias pendientes con la explicación privada
(`reports`) y el identificador de quien lo propuso (`proposedBy`), nunca su correo.

Lo denunciado va primero porque ya está publicado y con el aviso puesto. Entre lo propuesto, los
padres van antes que lo que cuelga de ellos: es el orden en que se pueden aprobar.

`php bin/console app:moderation:check-queue-size` falla si la cola supera un umbral, para un cron.

### 6.2 Acciones de moderación

| Objetivo | Acciones | Efecto |
|---|---|---|
| **Profesor** (`/professors/{id}/moderate`) | `approve`, `reject`, `hide`, `restore`, `dismiss` | Aprobar lo publica; ocultar o rechazar lo retira de listados, búsqueda y enlaces directos, y sus reseñas dejan de ser visibles |
| **Reseña** (`/reviews/{id}/moderate`) | `hide`, `restore` | Ocultar la saca de las lecturas públicas y de la media; restaurar la devuelve |
| **Grado, asignatura o vínculo** (`/degrees\|subjects\|professor_subjects/{id}/moderate`) | `approve`, `reject` | Aprobar lo publica; rechazar lo retira, también si ya estaba publicado, y cierra sus denuncias |
| **Usuario** (`/users/{id}/ban`) | `ban`, `unban` | Ver abajo |

Aprobar una asignatura exige que su grado esté publicado, y aprobar un vínculo, que lo estén el docente y
la asignatura. Rechazar un elemento **rechaza también lo pendiente que cuelga de él**; lo ya publicado
deja de verse mientras su padre esté retirado, y vuelve si se aprueba de nuevo.

Confirmar (`dismiss`) o rechazar a un profesor **cierra también sus denuncias pendientes**. Ocultarlo no:
sigue en la cola para poder restaurarlo.

Las reseñas se consultan en `GET /api/admin/reviews?professor={id}`: todas las no borradas, también las
ocultas y las de cuentas suspendidas, con `author` (`id`, cuántas reseñas tiene y si está suspendido),
nunca su correo. Se moderan por el `id` interno; `publicId` sirve para reconocerlas en la ficha.

Todas son **reversibles** y quedan registradas con quién las ejecutó y cuándo. No hay ninguna acción
de moderación que borre contenido de forma definitiva: la única eliminación real del sistema es la
que ordena una supresión por derechos.

### 6.3 Suspender una cuenta

No se puede suspender una cuenta de administración, tampoco la propia.

`GET /api/users` da lo necesario para decidir: identificador, universidad, si está verificada o suspendida
y cuántas reseñas tiene. Se puede filtrar con `?isBanned=true`. Nunca el correo.

Banear a un usuario, en un solo movimiento:

- Le impide iniciar sesión.
- **Retira todas sus reseñas de las medias** de los profesores, marcándolas como excluidas. También las
  que ya estaban ocultas: restaurar una mientras dura la suspensión no la devuelve a la media.
- Las quita de las lecturas públicas.

Desbanear lo revierte, con un matiz: **no devuelve a la media una reseña que un administrador ocultó
mientras el usuario estaba suspendido**. Ese matiz era un error real —el sistema sumaba y restaba la
misma reseña dos veces, y la nota media de un profesor podía quedarse en negativo— y hoy la condición
"esta reseña cuenta" vive en un único sitio del código, no copiada en cada camino.

Si aun así los datos se descuadran, `php bin/console app:professors:recalculate-aggregates` compara
cada media, asignatura a asignatura, con la realidad y `--fix` la corrige.

### 6.4 Resolver denuncias

`POST /api/reports/{id}/resolve` con `uphold` (dar la razón y retirar), `correct` (dar la razón sin retirar
nada, tras corregir el dato) o `dismiss` (desestimar).

Dar la razón **aplica la retirada automáticamente** según el objetivo: oculta la reseña (y sale de la
media) o el docente. Sobre asignaturas y grados no hay acción automática: el administrador decide si
corrige los datos o los retira. Desestimar deja el contenido como está y silencia el aviso público
durante 30 días. Si quien denunció dejó un correo, recibe la decisión. Dar la razón cierra también las
demás denuncias pendientes de lo mismo. Una denuncia resuelta o desestimada es un estado final; reabrir un
caso exige una denuncia nueva.

### 6.5 Resolver solicitudes de derechos (RGPD) y de réplica

Llegan por `POST /api/data_requests`: acceso, rectificación, supresión, oposición y **réplica**, que no es
un derecho del RGPD pero sigue el mismo circuito. `subject` dice de quién son los datos:

| `subject` | Quién | Tiene que indicar | Cómo se acredita |
|---|---|---|---|
| `professor` | Docente con ficha | Su ficha, o su universidad y asignaturas (`about`) | Confirma el correo y un admin comprueba la identidad |
| `account` | Quien tiene cuenta | El mensaje. Solo rectificación y oposición: lo demás lo hace desde Mi cuenta | La sesión |
| `other` | Otra persona, por ejemplo quien denunció sin cuenta | De qué nos conoce (`about`). No puede pedir réplica | Como el docente |

**Confirmar el correo.** El acuse lleva un enlace (`/confirmar-solicitud`). Hasta que se abre no se avisa a
`ADMIN_EMAIL` ni se puede acreditar la identidad: cualquiera puede escribir un correo ajeno. Confirmarlo
prueba que el buzón es suyo, no quién es. El panel dice además si es de una universidad, de qué colectivo y si
coincide con la de la ficha.

La respuesta pública no revela si la ficha indicada existe. De una solicitud con cuenta no se enseña el correo
al administrador, solo la cuenta: su **nota de resolución es la respuesta** y se envía.

`GET /api/data_requests`, ordenadas por **fecha límite de SLA** (30 días desde su recepción): lo que
antes vence, primero. El circuito es `pending` → `in_review` → `resolved` / `rejected`, y las
transiciones están controladas.

**No se puede resolver una solicitud sin haber acreditado antes la identidad del solicitante.** No es
una recomendación del proceso, es un bloqueo del código: sin esa acreditación no hay forma de saber
si quien pide borrar una ficha es la persona reseñada o alguien a quien le molestan sus valoraciones.
Queda registrado qué administrador la verificó y cuándo.

Al resolver o rechazar, el solicitante recibe un correo. **Salvo con cuenta, la nota de resolución es interna
y no se envía**: si el motivo de un rechazo no es la falta de identidad, hay que contárselo aparte.

**Réplica.** El mensaje es privado. El acuse promete que alguien se pondrá en contacto antes de publicar
nada, y resolverla **no publica nada**: la réplica la publica después un administrador.

**Al resolver una oposición**, el docente queda oculto: su ficha, sus vínculos y sus reseñas dejan de ser
públicos, no admite reseñas nuevas y ya no se puede restaurar.

**Al resolver una supresión**, el sistema, en una sola transacción:

- Borra lógicamente todas las reseñas del profesor y las retira de su media.
- Las etiquetas de esas reseñas dejan de ser públicas con ellas; al ser respuestas cerradas, no se
  borran, igual que las puntuaciones.
- Elimina las réplicas del profesor.
- Sustituye el nombre del profesor por "Datos suprimidos por solicitud RGPD" y rechaza la ficha y sus
  vínculos: ya no se puede volver a publicar.
- Borra el nombre de donde haya podido acabar: textos y notas de denuncias, otras solicitudes suyas
  (que se cierran) y propuestas repetidas sin publicar. De la propia solicitud solo quedan el tipo, las
  fechas y quién acreditó la identidad.
- Guarda una **huella** (HMAC con `APP_SECRET`) del nombre y la universidad, sin acentos, mayúsculas ni
  orden. Quien intente proponerlo otra vez recibe el 409 de siempre. Si la ficha no tenía asignaturas ni
  se sabe la universidad de quien la propuso, el bloqueo vale para todas.

Si la supresión la pide otra persona (`other`), se borran su correo y su texto de denuncias y solicitudes
cerradas.

### 6.6 Réplica del profesor

`PUT` y `DELETE /api/admin/professor_subjects/{id}/reply`. El profesor no publica nada directamente: la pide,
el administrador habla con él, acredita su identidad y publica el texto acordado. Es texto plano de hasta 1000
caracteres, sin HTML. Volver a enviarla la sustituye.

Se guarda qué administrador la publicó y cuándo; en público salen solo el texto y el día, en el resumen y
junto a su asignatura, aunque no tenga reseñas. Desaparece con la ficha si el profesor se oculta, y
se borra en una supresión.

### 6.7 Catálogo

Crear y editar universidades y sus dominios de correo, editar y borrar cualquier profesor, grado o asignatura. Borrar un
elemento del que cuelga otro (una universidad con grados, un grado con asignaturas) devuelve 409 en
vez de arrastrar el contenido en cascada.

**Etiquetas de reseña.** Se gestionan en la pestaña «Etiquetas» del catálogo. Deben describir la
docencia, no a la persona. Una etiqueta en uso no se puede borrar (409): se **retira**
(`active: false`). Una retirada:

- deja de ofrecerse y ninguna reseña puede añadirla (422);
- **se sigue mostrando en las reseñas que ya la llevaban**, porque es lo que su autor respondió, y
  editarlas conservándola no falla;
- si el autor la quita, no puede volver a ponerla hasta que se reactive.

Cuentan como uso también las reseñas borradas lógicamente. Renombrar una etiqueta cambia el texto en
todas las reseñas que la llevan: solo debe hacerse para corregir la redacción, no el sentido.

### No puede

- **Leer el correo de un usuario a través de la API.** Ni los administradores: el campo no es
  serializable en ninguna operación. Para eso hay que entrar en la base de datos, que es una acción
  con otro rastro y otra barrera.
- Ver ni recuperar contraseñas: solo hay hashes.
- Escribir o editar una reseña en nombre de otro: la API responde 403. Puede ocultarla y borrarla, no
  cambiar su contenido: la moderación decide qué se publica, no qué opina alguien.
- Deshacer una baja de cuenta ni una supresión por derechos.
- Conceder `ROLE_ADMIN` a nadie desde la aplicación.

---

## 7. Sesiones y seguridad de acceso

- El **token de acceso** (JWT) dura 15 minutos y vive **solo en memoria** del navegador: no se guarda
  en `localStorage`, así que un script inyectado no puede robarlo del almacenamiento.
- El **token de refresco** viaja en una cookie `HttpOnly` que el JavaScript nunca lee, dura 30 días y
  es **de un solo uso**: cada renovación lo invalida y emite otro. Si alguien lo robara y lo usara,
  la sesión legítima dejaría de funcionar — el robo se nota.
- Recargar la página pierde el token de acceso y lo renueva en silencio con la cookie. Cerrar sesión
  la borra del servidor, no solo del navegador.
- **Límites de frecuencia** vigentes en producción, por IP o por usuario según el caso:

  | Acción | Límite |
  |---|---|
  | Login, por IP | 30 por minuto |
  | Login, por IP y correo | 5 por minuto |
  | Registro | 30 cada 10 minutos |
  | Recuperar contraseña | 3 por hora |
  | Crear o editar reseñas | 10 por hora |
  | Denunciar, por IP | 5 cada 10 minutos |
  | Solicitudes de derechos | 5 por día |
  | Acuses a un mismo correo | 5 por día |

  El login lleva dos límites: uno holgado por IP, porque un campus entero sale a internet por la misma, y
  otro estricto **por IP y correo a la vez**. Nunca solo por correo: permitiría bloquear a propósito el
  acceso de otra persona sin más que fallar cinco veces en su nombre.

---

## 8. Lo que no puede hacer nadie

- **Leer el correo de otro usuario** por ninguna vía de la API.
- **Publicar una reseña con texto libre**: el modelo no tiene ese campo.
- **Publicar texto propio**: el único texto redactado que se ve es la réplica de un profesor, y la publica
  un administrador.
- **Borrar del todo una reseña.** El borrado siempre es lógico, salvo en una supresión por derechos.
- **Denunciar dos veces el mismo contenido** con la misma cuenta y una denuncia ya pendiente.
- **Publicar algo en el catálogo sin que lo apruebe un administrador.**
- **Volver a proponer a un docente que pidió su supresión** en la misma universidad.
- **Reseñar sin cuenta verificada**, ni con un correo que no sea de una universidad registrada.
- **Provocar una retirada automática por acumulación de denuncias**: siempre decide una persona.
- **Ver contenido retirado por moderación**, ni con el enlace directo.
- **Recuperar una cuenta dada de baja.**

---

## 9. Qué no está resuelto

Honestidad sobre los límites actuales, para que nadie los descubra en producción:

- **Los documentos legales de `legal/` siguen siendo borradores.** Describen con precisión lo que el
  sistema hace, pero el LIA —la evaluación de interés legítimo que justifica publicar valoraciones
  nominales de personas identificadas— **no está firmado por un jurista**. Es el requisito que falta
  para poder abrir el sitio al público, y no lo cierra ninguna línea de código.
- **En una asignatura con pocas reseñas, el docente puede imaginar quién ha escrito cada una.** Se enseñan
  desde la primera por decisión del propietario. Lo que queda para proteger al autor es no publicar su
  nombre ni la fecha, y el aviso que se le da antes de publicar.
- **Dos reseñas simultáneas de la misma pareja pueden descuadrar la nota del listado** (`rating`), que se
  suma en PHP. El resumen no se ve afectado: se cuenta en cada lectura. Lo detecta y corrige
  `app:professors:recalculate-aggregates`.
- **Los bloqueos de supresión dependen de `APP_SECRET` y de escribir el nombre completo**: cambiar el
  secreto los deja sin efecto, y una variante con menos apellidos no se detecta. La red que queda es que
  ningún docente se publica sin que lo apruebe un administrador.
- **Una supresión no toca otra ficha publicada con el mismo nombre**: podría ser otra persona. Hay que
  revisarlo a mano.
- **No hay circuito de reclamación de ficha**: el campo `isClaimed` existe en la base de datos y
  ningún flujo lo usa.
- **No se puede retirar de golpe una etiqueta de las reseñas que ya la llevan.** Si una resultara
  inapropiada, hoy solo cabe retirarla para reseñas nuevas y renombrarla.
- **La verificación de identidad en las solicitudes de derechos es manual** y no está definido qué
  documentación se admite ni cómo se destruye después.
- **El envío real de correo no se ha probado contra un SMTP de producción.** Alta, recuperación y
  baja están cubiertos por tests, pero la suite usa un transporte nulo.

---

## 10. Lo que enseña el historial de git

Todo lo de esta sección ya está corregido. Se documenta porque los cuatro fallos más graves que ha
tenido el proyecto entraron por la misma puerta, y saber cuál es esa puerta vale más que la lista de
parches.

### 10.1 El patrón

**Ninguno de los fallos graves fue un error al escribir código nuevo.** Todos fueron cambios que
retiraron o transformaron algo y dejaron atrás lo que dependía de ello: el código muerto, los tests,
los índices, la documentación. El síntoma común es que el repositorio seguía *afirmando* cosas que
habían dejado de ser ciertas.

Y no se detectaron porque **la CI llevaba tiempo en rojo**. Cuando el pipeline falla siempre, deja de
informar: es ruido de fondo. Los tests describían el comportamiento correcto —contraseñas
verificadas, profesores pendientes de aprobación, denuncias sin duplicar— pero nadie leía lo que
decían.

### 10.2 Los cuatro casos

| Commit | Qué cambió | Qué se quedó atrás |
|---|---|---|
| `32c8541` *sprint 6* | Quitó la verificación por correo y la restricción de dominio universitario | El token de verificación en `User`, la vista `VerifyEmailView` del frontend llamando a una ruta borrada, los tests que exigían 422 y, sobre todo, la política de privacidad y el LIA, que seguían describiendo una verificación inexistente |
| `e6152f3` *cambios en frontend* | Rediseñó el modelo de reseña (fuera texto libre, dentro 33 campos estructurados) | 13 ficheros de test usando métodos eliminados, una llamada a `setDescription()` en el circuito de supresión RGPD —que reventaba con error fatal la única obligación legal con plazo— y el catálogo de etiquetas, que ninguna reseña podía usar hasta que se volvió a enganchar |
| `e6152f3` *cambios en frontend* | Aceptó tal cual un diff autogenerado por Doctrine (`Version20260625191333`, con su `// this up() migration is auto-generated, please modify it to your needs` intacto) | **Cuatro índices borrados sin querer**, entre ellos los dos únicos parciales que impedían denunciar dos veces el mismo contenido. Doctrine propone eliminar todo índice que no encuentre declarado en las entidades, y los índices parciales y GIN no se declaran ahí |
| `2b2cf75` *likes* | Reescribió `ReviewOutputProvider` y eliminó su método estático `map()` | Tres llamadas a ese método en los processors de escritura: **crear, editar y moderar una reseña devolvían error 500**, o sea el camino principal del producto |

### 10.3 Qué evita que se repita

- **La CI tiene que estar en verde.** Es la única forma de que un test roto signifique algo. La forman PHPUnit, PHPStan nivel 8,
  php-cs-fixer, Vitest y Playwright en cuatro navegadores.
- **PHPStan nivel 8 detecta exactamente esta clase de fallo** —llamadas a métodos que ya no
  existen— y habría atrapado dos de los cuatro casos antes de llegar a producción.
- **Una migración autogenerada se lee entera antes de aceptarla.** Si conserva el comentario de
  "auto-generated, please modify it to your needs", es que nadie la ha revisado.
- **Retirar una función es un trabajo completo**: código, tests, documentación y textos legales. Si
  no se termina, lo que queda no es código muerto inofensivo, es documentación falsa.

### 10.4 Los secretos que estuvieron en el historial

`backend/.env` y `.env.dev` se versionaron con `APP_SECRET` y `JWT_PASSPHRASE` reales. El 23 de diciembre
de 2026 se reescribió el historial con `git filter-repo` para borrarlos, y todos los commits cambiaron de
identificador. La clave privada JWT nunca se subió.

- **Esos valores se dan por comprometidos para siempre.** El repositorio fue público: no reutilizarlos en
  ningún entorno.
- Un clon anterior a esa fecha hay que borrarlo y volver a clonar. Fusionarlo devolvería los secretos.
- La CI busca secretos en el historial completo, no solo en el estado actual.
- La contraseña de base de datos de ejemplo (`!ChangeMe!`) sigue en `compose.yaml` como valor por
  defecto de desarrollo. En producción, `compose.prod.yaml` exige `DB_PASS` y falla si no está
  definida, en vez de arrancar con ella.

---

## 11. Referencias rápidas

`php bin/console app:pilot:metrics` resume el piloto: parejas publicadas con 5 o más reseñas, altas
verificadas y altas con primera reseña. Solo cuenta filas: ni cookies ni datos personales.

| Quiero saber… | Fichero |
|---|---|
| Qué campos tiene una reseña | `backend/src/Entity/Review.php` |
| Cómo se validan sus etiquetas | `backend/src/ApiResource/ReviewInput.php` y `backend/src/State/ReviewProcessor.php` (`resolveTags`) |
| Cuándo una reseña es visible | `backend/src/Repository/ReviewRepository.php` (`publicQueryBuilder`) |
| Cuándo una reseña cuenta en la media | `backend/src/Service/ReviewAggregate.php` |
| Con cuántas reseñas se deja de avisar | `ProfessorSubject::FEW_REVIEWS` |
| De dónde salen las cifras del resumen | `backend/src/State/ProfessorSummaryProvider.php` |
| Qué ve cada lector de una reseña | `PublicReviewOutput` (cualquiera) y `ReviewOutput` (autor y administración), en `backend/src/ApiResource/` |
| Qué parte del catálogo ve cada uno | `backend/src/Doctrine/Extension/CatalogVisibility.php` |
| Qué se borra en una supresión | `backend/src/Service/ProfessorErasure.php` |
| Cuándo sale el aviso de denuncia | `backend/src/Service/ReportFlag.php` |
| Correos de aviso | `backend/src/Service/Notifier.php` |
| Quién puede editar qué | `backend/src/Security/Voter/` |
| Qué exige cada endpoint | atributos `security:` en `backend/src/Entity/` |
| Transiciones de moderación | `backend/src/State/*ModerationProcessor.php` |
| Circuito de derechos RGPD | `backend/src/State/DataRequestResolutionProcessor.php` |
| Límites de frecuencia | `backend/config/packages/rate_limiter.yaml` |
| Puesta en marcha | `README.md` |
