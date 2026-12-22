---
name: docentrate-diseno
description: Usar al crear, migrar o revisar cualquier pantalla, componente, texto o color del frontend de DocentRate. Fija identidad, tokens, reglas para enseñar valoraciones, tono, componentes y comprobaciones.
---

# Diseño de DocentRate

**Idea:** «Expediente claro» con «cada punto es un estudiante». Blanco, tinta azul y petróleo; filas, no tarjetas; bajo cada cifra, de quién sale. Joven y serio: ni formulario de ministerio, ni web de cotilleo, ni plantilla.

Muestra viva: `npm run dev` y abrir `/_diseno` (solo desarrollo, datos inventados). Mirarla antes de crear nada.

## Tokens

En `frontend/src/styles/tokens.css`; la base, en `base.css`, se activa con la clase `dr` que pone `AppShell`.

| Token | Uso |
|---|---|
| `ink`, `ink-soft` | Texto y texto secundario |
| `petrol`, `petrol-deep` | Acción y dato; al pasar por encima |
| `petrol-wash`, `petrol-tint` | Superficie y realce |
| `edge`, `line` | Borde de control; filete entre reseñas y sobre la barra de publicar |
| `you` | Amarillo: solo «tú» (tu punto, tu nota, tu reseña), la selección de texto y el foco sobre fondo oscuro |
| `fault` | Solo errores de la interfaz |

- **Letra:** `font-ui` (Schibsted Grotesk) para todo; `font-reading` (Source Serif 4) solo para explicaciones y respuestas de docentes. No hay tercera familia ni cursiva.
- **Tamaños:** `text-note`, `body`, `reading`, `lead`, `heading`, `title`, `figure`, `name`, `display`.
- **Formas:** `rounded-control` en controles, `rounded-panel` en superficies, círculo para puntos y píldora solo para etiquetas. Sin sombras.
- **Iconos:** Phosphor compilado, `~icons/ph/…`. Pocos, y siempre con texto o `aria-label`.
- **Movimiento:** un solo gesto, los puntos que se posan (`animate-land`, 160 ms, hasta 250 ms con el escalonado). Lo demás, cambios de color de 150 ms. Nada con movimiento reducido.
- Mientras queden vistas antiguas convive la paleta de Tailwind; en lo nuevo la prohíbe `tests/design/tokens.test.ts`. Al migrar la última, seguir los comentarios de `tokens.css` y `base.css`.

## Cómo se enseña una valoración

1. **Nunca una media sola.** Nota, reparto y procedencia van juntos: `ScoreFigure`. Formato `7,3 / 10`, sin partir.
2. **Procedencia bajo cada cifra:** cuántos, quiénes y qué cursos. Al sumar asignaturas se cuentan **reseñas**, no estudiantes: una persona puede haber cursado dos.
3. **Un punto = un estudiante** (en «En conjunto», una reseña). Mismo tamaño siempre; solo encoge si una columna no cabe. Con pocas reseñas, el gráfico se ve pequeño a propósito.
4. **Menos de 5:** ni nota, ni respuestas, ni reseñas. `ReviewProgress`: «3 de 5: faltan 2». Nunca un 0. La misma regla para cada pregunta con menos de 5 respuestas.
5. **Un solo color para todos los valores.** Ni rojo/verde ni adjetivos sobre la nota. Los extremos se rotulan («Muy fácil», «Muy difícil»).
6. **Sin contestar no es «no».** Se cuenta sobre quienes contestaron: «8 de 10 dicen que explica bien».
7. **Manda la asignatura.** «En conjunto» va al final y avisa de que mezcla.
8. **Sin notas en el buscador, ni rankings, comparativas entre docentes, estrellas, emojis, fotos o medallas.**
9. **Todo gráfico tiene su texto.** Los puntos llevan `aria-hidden`; al lado va la cifra o una lista para lector de pantalla.

## Reseñas, respuestas y denuncias

- **Reseña (`ReviewRow`):** curso, tres notas, solo lo contestado y etiquetas. Sin nombre, alias ni fecha. Filas con filete, nunca tarjetas. La propia lleva el punto amarillo y «Editar», no «Útil» ni «Denunciar».
- **Ningún punto del resumen enlaza, resalta ni filtra una reseña concreta.**
- **Respuesta del docente (`ReplyNote`):** texto plano con sus saltos de línea, jamás `v-html`. Rótulo «Respuesta de …», «Identidad comprobada» y fecha. Sale también con menos de 5 reseñas. Se pliega solo en móvil y por encima de 700 caracteres.
- **Contenido denunciado (`ReportedNotice`):** texto literal «Alguien ha denunciado este contenido. Puede contener errores.», con icono y a tres niveles (página, asignatura, reseña). Habla del contenido, nunca del docente. Sin rojo. No dice quién, cuántas veces ni por qué, y no oculta nada.
- **«¿Ves un error? Avísanos»** está en todas las fichas. Al enviar: «Recibido, lo estamos revisando».

## Formularios

- Nada preelegido. La nota es `ScaleField`: diez radios, dos filas de cinco en móvil.
- Primero lo obligatorio; lo opcional va después, con «Sin contestar» a la vista y «Quitar» para deshacer.
- El botón de enviar no se desactiva: al pulsarlo dice qué falta y lleva el foco al primer fallo.
- Error = qué hacer: «Elige una nota de dificultad.», no «Campo obligatorio».

## Tono

Español de España, de tú, frases cortas y verbos concretos. «Docente», no «profe». Sin exclamaciones, chistes sobre personas o suspensos, cifras inventadas ni testimonios.

| Sí | No |
|---|---|
| «Con menos de cinco reseñas no enseñamos nada.» | «¡Sé el primero en valorar!» |
| «Esta aula está vacía» (404) | «Ups, error 404» |
| «Falta tu punto» | «Únete a la comunidad» |

**Tampoco:** antetítulos en mayúsculas, secciones numeradas 01/02/03, metadatos «A · B · C», flechas en cada enlace, tres tarjetas iguales, filetes en todas partes, degradados ni fondo crema.

## Componentes (`frontend/src/components/`)

| Carpeta | Piezas |
|---|---|
| `layout` | `AppShell` (marco obligatorio), `SiteHeader`, `SiteFooter`, `WordMark`, `EmptyClassroom` |
| `ui` | `BaseButton`, `TextField`, `SelectField`, `ScaleField`, `YesNoField`, `ChoiceField`, `TagPicker`, `BaseDialog`, `NoticeBox`, `EmptyState`, `FieldError` |
| `ratings` | `ScoreFigure`, `DotPlot`, `DotStrip`, `ScoreTrack`, `ProvenanceLine`, `AnswerSummary`, `ReviewProgress`, `ReplyNote`, `ReportedNotice`, `CalculationDialog` |
| `review` | `ReviewForm`, `ReviewList`, `ReviewRow`, `ReportDialog` |
| `professor`, `search` | `ProfessorReport`, `SubjectReport`; `SearchBox` |

Tipos en `types/ratings.ts`; textos de preguntas y formatos en `utils/ratings.ts`. No repetirlos en una vista. Diálogos, pestañas y buscador, sobre Reka UI. Los componentes no llaman a la API: reciben datos y emiten eventos.

## Antes de dar algo por hecho

1. Capturas a 360, 768 y 1440 px, **miradas**, y al menos una ronda de corrección. Con 3, 12 y 40 reseñas si hay datos.
2. Sin desbordamiento a 320 px. axe sin fallos graves ni críticos. Todo con teclado y foco visible; controles de 44 px.
3. Estados: vacío, cargando, error, denunciado y sin sesión.
4. Componente nuevo o estado nuevo: a `/_diseno/componentes`, con test en `frontend/tests/design/`.
5. Sin peticiones a terceros ni violaciones de la CSP. `npm run build`, `npm run test:coverage` y `npm audit` en verde.
6. ¿Serviría igual con otro logo? Entonces falta idea.
