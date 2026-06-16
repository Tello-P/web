> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** Este documento es un punto de partida técnico para la
> evaluación de interés legítimo (LIA, Legitimate Interest Assessment) de DocentRate. No constituye
> asesoramiento legal ni sustituye la validación por un profesional especializado en protección de
> datos. Ningún criterio de aceptación de I0.4 que dependa de esta validación debe marcarse como
> cumplido hasta que un jurista la firme.

# LIA — Reseñas nominales de profesores

## 1. Identificación del tratamiento

DocentRate publica reseñas de profesores universitarios, vinculadas al nombre del profesor (dato
personal), redactadas por usuarios verificados de forma anónima de cara al público (el autor de la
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
- **Impacto en el profesor:** riesgo de reseñas difamatorias, sesgadas o falsas. Mitigado por: regla de
  una reseña por usuario+profesor+asignatura, cooldown de 30 días, circuito de moderación y denuncias
  (Sprint 4, fuera de alcance de esta fase), derecho de oposición/rectificación (Sprint 5).
- **Salvaguardas técnicas ya implementadas en esta fase:** el autor de la reseña nunca se expone
  (anonimato por ausencia de `email` en la serialización, ver `User.php`); las puntuaciones agregadas no
  llevan timestamp de hora exacta.

## 3. Conclusión

**PENDIENTE.** Requiere validación por asesoría jurídica especializada en protección de datos antes de
considerar cerrado I0.4, según marca el documento de planificación (gate que bloquea Sprint 1 en el
proceso real; en esta implementación se ha avanzado el código de Sprint 1 con el consentimiento expreso
del usuario, dejando esta validación legal como tarea pendiente explícita).
