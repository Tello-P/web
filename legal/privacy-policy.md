> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar ni considerar vigente sin validación por
> un profesional de protección de datos. Este texto describe con precisión lo que el sistema hace hoy,
> que es la materia prima de esa revisión, pero no sustituye la redacción legal.

# Política de privacidad de DocentRate

_Última revisión técnica: 12 de agosto de 2026._

## 1. Responsable del tratamiento
[A completar: razón social, NIF, dirección, contacto del Delegado de Protección de Datos si aplica.]

## 2. Datos que tratamos

- **Email institucional:** uso exclusivo para autenticación y para acreditar la condición de
  estudiante. En el alta se comprueba que el dominio pertenece a una universidad registrada y se envía
  un enlace de verificación de un solo uso, válido 24 horas; la cuenta no puede iniciar sesión hasta
  abrirlo. Nunca se expone públicamente ni se incluye en ninguna respuesta de la API (`User::$email`
  no lleva grupo de serialización, y hay un test que lo comprueba contra las respuestas reales).
- **Username:** alias público, único dato identitario que aparece en reseñas y comentarios.
- **Contraseña:** almacenada como hash. Se exige un mínimo de 12 caracteres y se rechazan las que
  aparecen en filtraciones públicas conocidas.
- **Reseñas:** puntuaciones, respuestas de opción cerrada sobre la asignatura y etiquetas elegidas de
  un catálogo cerrado, más la fecha truncada a día (nunca la hora exacta). Desde el rediseño del
  formulario, una reseña no contiene texto libre.
- **Comentarios:** texto libre escrito por usuarios sobre una reseña, con un máximo de 1000
  caracteres. Son públicos y quedan asociados al alias de su autor.
- **Denuncias y solicitudes de derechos:** motivo, contenido señalado y, en las solicitudes de
  ejercicio de derechos, el nombre y el email que facilita quien las presenta.
- **Direcciones IP:** se usan de forma transitoria como clave de los límites de frecuencia
  (registro, login, recuperación de contraseña, denuncias). No se guardan junto a ningún contenido
  publicado ni junto a las solicitudes de derechos.

## 3. Base legal
- Cuenta de usuario y autenticación: ejecución de una relación contractual (términos de uso).
- Publicación de reseñas nominales: interés legítimo, ver [LIA](lia-review-nominal.md) (pendiente de
  cierre jurídico).

## 4. Conservación

- **Cuentas:** hasta que la persona se da de baja. La baja es autoservicio desde los ajustes de la
  cuenta y es inmediata: sus reseñas dejan de mostrarse y de contar en la nota de los profesores, sus
  comentarios se borran y el registro de usuario se anonimiza (email y alias se sustituyen por
  valores sin significado, la contraseña queda inutilizable y la sesión se invalida). La fila no se
  elimina físicamente porque el histórico de moderación —denuncias resueltas, decisiones tomadas— la
  referencia, y borrarla dejaría sin rastro por qué se retiró un contenido.
- **Contenido suprimido por solicitud de un profesor:** las reseñas asociadas se borran lógicamente,
  sus comentarios se eliminan y el nombre del profesor se sustituye.
- [A completar tras revisión jurídica: plazos de cuentas inactivas, logs y copias de seguridad.]

## 5. Derechos de las personas interesadas

Acceso, rectificación, supresión, oposición, portabilidad y limitación.

- **Usuarios registrados:** rectificación del alias, cambio de contraseña y supresión de la cuenta
  desde la propia aplicación, sin intermediarios.
- **Profesores reseñados y terceros:** formulario público de solicitud, con verificación previa de
  identidad antes de resolver. Ver el [SLA de ejercicio de derechos](rights-exercise-sla.md).

## 6. Destinatarios y transferencias
[A completar: proveedores de hosting/email, ¿transferencias fuera del EEE?]

## 7. Seguridad

- Autenticación con JWT de vida corta; el token de refresco viaja en una cookie `HttpOnly` que el
  JavaScript de la aplicación nunca lee, es de un solo uso y se invalida al cerrar sesión o darse de
  baja.
- Contraseñas con hash, mínimo de 12 caracteres y comprobación contra filtraciones conocidas.
- Anonimato del autor por diseño: el email no es serializable, no se filtra a posteriori.
- Límites de frecuencia en login, registro, recuperación de contraseña, publicación de reseñas y
  comentarios, denuncias y solicitudes de derechos.
- En producción: TLS obligatorio, HSTS, cabeceras de seguridad y CSP tanto en la API como en la
  aplicación web, y copias de seguridad cifradas con retención definida.

---

**Estado:** borrador técnico actualizado al comportamiento real del sistema. Pendiente de redacción
legal completa y firma de validación antes de publicarse.
