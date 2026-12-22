> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar sin validación legal.

# Política de moderación de DocentRate

_Última revisión técnica: 22 de diciembre de 2026._

## 1. Principios
- Las reseñas deben referirse a la labor docente, no a características personales ajenas a la
  actividad profesional.
- Una reseña por usuario, profesor y asignatura, con un periodo de 30 días antes de poder
  reemplazarla.
- Quien publica es un estudiante con email institucional verificado. No es una garantía de veracidad,
  pero pone un coste real a crear cuentas desechables para inflar o hundir a un profesor.

## 2. Contenido prohibido
[A completar con asesoría legal: insultos, datos personales del profesor más allá del nombre público,
acusaciones no verificables, contenido discriminatorio.]

Nota técnica: el formulario de reseña no admite texto libre —son puntuaciones, respuestas
cerradas y etiquetas de un catálogo que mantiene la administración—, y no existen
comentarios. El único contenido redactado es la réplica del profesor, que publica la administración.

## 3. Circuito de denuncias y revisión

Implementado y en funcionamiento:

- **Qué se puede denunciar:** reseñas, profesores, asignaturas, grados y usuarios. Un
  mismo usuario no puede denunciar dos veces el mismo contenido mientras su denuncia siga pendiente.
- **Cola de moderación** (`/admin/moderation`, solo administración): lo denunciado aparece primero,
  seguido de los profesores propuestos por usuarios y todavía sin aprobar.
- **Alta de profesores:** un profesor creado por un usuario queda pendiente y no aparece en el
  listado público hasta que la administración lo aprueba. Publicar primero y revisar después
  convertía la moderación en un trámite retroactivo sobre el nombre de una persona real.
- **Acciones disponibles:** ocultar y restaurar reseñas; aprobar, ocultar o rechazar
  profesores; suspender (banear) cuentas, lo que además retira sus reseñas de las notas medias.
  Todas son reversibles y quedan registradas con quién las hizo y cuándo.
- **Retirada de contenido por solicitud de derechos:** ver el
  [SLA de ejercicio de derechos](rights-exercise-sla.md).

## 4. Derecho de respuesta del profesor
El profesor puede solicitar supresión u oposición, y también una réplica pública. La réplica no la publica
él: la administración acredita su identidad, acuerda con él el texto (hasta 1000 caracteres) y lo publica
junto a la asignatura correspondiente. Queda registrado quién la publicó y cuándo.

[A completar con asesoría legal: plazos y criterios para rechazar una réplica.]

---

**Estado:** las secciones 1 y 3 describen el circuito ya implementado. Las secciones 2 y 4 siguen
pendientes de validación jurídica.
