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

- **Qué se puede denunciar y quién:** docentes, asignaturas, grados y reseñas, con o sin cuenta. Motivos:
  dato incorrecto, contenido inapropiado, contenido ilegal u otro. El aviso de contenido ilegal exige
  una explicación y un correo de contacto.
- **Comunicación:** quien deja un correo recibe un acuse y, después, la decisión. Toda decisión la toma
  una persona; ninguna denuncia retira contenido por sí sola.
- **Aviso público:** mientras un contenido tiene una denuncia pendiente se muestra que alguien lo ha
  denunciado y que puede contener errores. No se dice quién, cuándo, cuántas veces ni por qué, y no lo
  oculta ni cambia su nota. Tras desestimar una denuncia, las nuevas no reactivan el aviso durante 30
  días.
- **Cola de moderación** (`/admin/moderation`, solo administración): lo denunciado primero, después los
  docentes que reciben 10 o más reseñas en un día y, al final, lo propuesto por usuarios.
- **Altas en el catálogo:** los docentes, grados, asignaturas y vínculos que propone un usuario quedan
  pendientes y solo los ven él y la administración hasta que se aprueban. Su autor recibe la decisión
  por correo.
- **Acciones disponibles:** ocultar y restaurar reseñas; aprobar, ocultar o rechazar
  docentes; aprobar o rechazar grados, asignaturas y vínculos; suspender (banear) cuentas, lo que además
  retira sus reseñas de las notas medias. Todas son reversibles, salvo rechazar a un docente.
- **Retirada de contenido por solicitud de derechos:** ver el
  [SLA de ejercicio de derechos](rights-exercise-sla.md).

## 4. Derecho de respuesta del profesor
El profesor puede solicitar desde el formulario público, con un mensaje privado, supresión u oposición, y también una réplica pública. La réplica no la publica
él: la administración acredita su identidad, acuerda con él el texto (hasta 1000 caracteres) y lo publica
junto a la asignatura correspondiente. Queda registrado quién la publicó y cuándo.

[A completar con asesoría legal: plazos, límites y criterios para rechazar una réplica.]

---

**Estado:** las secciones 1 y 3 describen el circuito ya implementado. Las secciones 2 y 4 siguen
pendientes de validación jurídica.
