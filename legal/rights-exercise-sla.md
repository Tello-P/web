> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar sin validación legal.

# SLA de ejercicio de derechos (RGPD)

## 1. Plazo de respuesta
Un mes desde la recepción de la solicitud (art. 12.3 RGPD), prorrogable dos meses más en casos
complejos, con notificación al interesado del motivo de la prórroga dentro del primer mes.

## 2. Canal de solicitud

- **Profesores reseñados y terceros:** formulario público (`POST /api/data_requests`), sin necesidad
  de cuenta. Registra tipo de derecho ejercido, nombre y email de contacto, mensaje y de quién son
  los datos: la ficha del profesor o, si no la encuentra, cómo localizarlos. Admite también peticiones de réplica. Se envía un acuse de recibo por correo y un
  aviso a la administración, sin datos personales. La respuesta del formulario es idéntica se identifique o no a un profesor existente, para no
  convertir el formulario en una forma de comprobar quién está en la base.
- **Usuarios registrados:** descarga de sus datos (con la contraseña) y supresión de la cuenta directamente
  desde los ajustes, sin esperar plazo alguno. Rectificación y oposición, desde la cuenta: la sesión acredita
  la identidad.

Cada solicitud registra su fecha límite de SLA en el momento de crearse, y la cola de administración
se ordena por esa fecha: lo que antes vence, primero.

## 3. Verificación de identidad

Primero, quien envía el formulario confirma su correo con un enlace. Sin eso no se puede dar por acreditada la
identidad. Confirmarlo prueba que el buzón es suyo, no que sea la persona de la ficha: eso lo comprueba después
un administrador.

Acreditar la identidad es un paso obligatorio del circuito, no una recomendación: el sistema no deja
resolver una solicitud sin haberla marcado como verificada, y registra qué administrador la acreditó
y cuándo. Sin ese paso no hay forma de saber si quien pide la supresión de una ficha es la persona
reseñada o alguien que quiere borrar sus valoraciones.

[A completar con asesoría legal: qué documentación concreta se admite como acreditación, y cómo se
conserva o destruye tras la verificación.]

## 4. Plantilla de respuesta

```
Asunto: Respuesta a su solicitud de ejercicio de derechos — DocentRate

Estimado/a [nombre],

Hemos recibido su solicitud de [acceso/rectificación/supresión/oposición/portabilidad/limitación]
con fecha [fecha]. [Resolución de la solicitud / motivo de denegación, si aplica].

[Si aplica: información sobre el derecho a presentar una reclamación ante la Agencia Española de
Protección de Datos.]

Atentamente,
DocentRate
```

## 5. Circuito interno

Implementado. Estados: `pending` → `in_review` → `resolved` o `rejected`, con transiciones
controladas (no se puede resolver saltándose la revisión, ni reabrir un caso cerrado: eso exige una
solicitud nueva).

Al resolver una **supresión**, el sistema borra lógicamente las reseñas del profesor, las retira de
su nota media, elimina sus réplicas publicadas y sustituye el nombre del profesor. También borra su nombre
de denuncias y solicitudes, incluidos los datos de contacto de la propia solicitud, y guarda una huella
irreversible que impide volver a proponerlo.

Al resolver una **oposición**, la ficha, sus vínculos y sus reseñas dejan de ser públicos y no se admiten
reseñas nuevas. Una **réplica** exige la misma acreditación de identidad, y resolverla no publica nada
por sí sola.

El solicitante recibe un correo al resolver o al rechazar. El de rechazo informa de que puede reclamar ante
la AEPD, pero solo da un motivo genérico: la administración debe comunicar aparte el concreto (art. 12.4
RGPD).

---

**Estado:** el circuito operativo (secciones 2, 3 y 5) está implementado y descrito aquí tal como
funciona. El compromiso de plazo y la sección 4 siguen pendientes de validación jurídica antes de
considerarse vigentes.
