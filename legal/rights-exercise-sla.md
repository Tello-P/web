> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar sin validación legal.

# SLA de ejercicio de derechos (RGPD)

## 1. Plazo de respuesta
Un mes desde la recepción de la solicitud (art. 12.3 RGPD), prorrogable dos meses más en casos
complejos, con notificación al interesado del motivo de la prórroga dentro del primer mes.

## 2. Canal de solicitud

- **Profesores reseñados y terceros:** formulario público (`POST /api/data_requests`), sin necesidad
  de cuenta. Registra tipo de derecho ejercido, nombre y email de contacto, mensaje y —si se conoce—
  el profesor afectado. La respuesta es idéntica se identifique o no a un profesor existente, para no
  convertir el formulario en una forma de comprobar quién está en la base.
- **Usuarios registrados:** rectificación del alias, cambio de contraseña y supresión de la cuenta
  directamente desde los ajustes, sin pasar por este circuito ni esperar plazo alguno.

Cada solicitud registra su fecha límite de SLA en el momento de crearse, y la cola de administración
se ordena por esa fecha: lo que antes vence, primero.

## 3. Verificación de identidad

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
su nota media, elimina los comentarios asociados —que son el único texto libre— y sustituye el
nombre del profesor. La supresión alcanza también a las reseñas ya borradas con anterioridad, cuyos
comentarios seguirían siendo públicos de otro modo.

---

**Estado:** el circuito operativo (secciones 2, 3 y 5) está implementado y descrito aquí tal como
funciona. El compromiso de plazo y la sección 4 siguen pendientes de validación jurídica antes de
considerarse vigentes.
