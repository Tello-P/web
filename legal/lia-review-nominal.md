> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** Este documento es un punto de partida técnico para la
> evaluación de interés legítimo (LIA, Legitimate Interest Assessment) de DocentRate. No constituye
> asesoramiento legal ni sustituye la validación por un profesional especializado en protección de
> datos. Ningún criterio de aceptación de I0.4 que dependa de esta validación debe marcarse como
> cumplido hasta que un jurista la firme.

# LIA — Reseñas nominales de profesores

## 1. Identificación del tratamiento

DocentRate publica reseñas de profesores universitarios, vinculadas al nombre del profesor (dato
personal), aportadas por usuarios verificados de forma anónima de cara al público (el autor de la
reseña no se expone; el profesor reseñado sí queda identificado).

## 2. Test de tres pasos (interés legítimo)

### 2.1 Test de finalidad
- **Interés perseguido:** ofrecer a estudiantes información veraz para elegir asignaturas/profesores
  dentro de su universidad.
- **¿Es legítimo?** A validar por jurista — argumento de partida: interés de información entre
  estudiantes, análogo a plataformas de reseñas ya aceptadas en otros sectores (empleadores, productos).

### 2.2 Test de necesidad
- **¿Existe una vía menos invasiva?** A valorar: ¿se podría anonimizar también al profesor (p. ej.
  agregando por asignatura sin nombre)? Pendiente de discusión — probablemente no, porque el valor del
  producto depende de la identificación del profesor.

### 2.3 Test de ponderación (balance de intereses)
- **Expectativas razonables del profesor:** a valorar — ¿espera razonablemente ser evaluado
  públicamente como parte de su actividad docente?
- **Impacto en el profesor:** riesgo de reseñas difamatorias, sesgadas o falsas.
- **Salvaguardas técnicas implementadas** (actualizado a 22 de diciembre de 2026 — este apartado es el
  que sostiene el lado "mitigado" del balance, así que conviene revisarlo cada vez que cambie el
  sistema):
  - Solo publican estudiantes con email de dominio universitario verificado por enlace de un solo
    uso. Es la salvaguarda de la que dependen todas las demás: sin ella, las cuentas son ilimitadas y
    gratuitas, y la regla de "una reseña por usuario" no significa nada.
  - Una reseña por usuario, profesor y asignatura, con 30 días antes de poder reemplazarla, y
    límites de frecuencia tanto al crear como al editar.
  - Las reseñas no admiten texto libre: son puntuaciones, respuestas cerradas y etiquetas de
    un catálogo que solo mantiene la administración, lo que reduce
    drásticamente la superficie de difamación. No hay comentarios de usuarios. El único texto redactado que
    se publica es la réplica del propio profesor, y lo publica la administración.
  - Las cifras se publican siempre con el número de reseñas y su reparto y, con menos de 5, con un aviso de que
    son poco fiables. **No hay un mínimo de reseñas para publicar**: es una decisión del titular que reduce las
    garantías de esta ponderación y debe valorarse en la revisión jurídica.
  - Cada usuario solo puede reseñar a profesores de su propia universidad, y declara haber cursado la
    asignatura con ese profesor.
  - Derecho de réplica: el profesor, una vez acreditada su identidad, puede hacer publicar un texto junto a
    cada asignatura.
  - Nada de lo que propone un usuario (docente, grado, asignatura o vínculo) es visible para otros hasta
    que la moderación lo aprueba, y lo que la moderación retira deja de ser accesible también por
    enlace directo.
  - Circuito de denuncias sobre docentes, asignaturas, grados y reseñas, abierto a cualquiera sin
    necesidad de cuenta, con respuesta por correo y con un aviso público mientras se revisan;
    suspensión de cuentas abusivas, que además retira sus valoraciones de las medias.
  - Derechos de oposición, rectificación y supresión operativos, con verificación de identidad
    obligatoria antes de resolver y con un bloqueo que impide volver a proponer a quien se suprimió (ver [SLA](rights-exercise-sla.md)).
  - El autor de la reseña nunca se expone (ni correo ni identificador, con tests que lo verifican; las cuentas no
    tienen alias). Tampoco se publica la fecha de la reseña, solo el curso académico, y su identificador público
    es aleatorio. Queda un riesgo residual: con pocas
    reseñas, el docente puede deducir quién las ha escrito. Se avisa al estudiante antes de publicar.

## 3. Conclusión

**PENDIENTE.** Requiere validación por asesoría jurídica especializada en protección de datos antes de
considerar cerrado I0.4, según marca el documento de planificación (gate que bloquea Sprint 1 en el
proceso real; en esta implementación se ha avanzado el código de Sprint 1 con el consentimiento expreso
del usuario, dejando esta validación legal como tarea pendiente explícita).
