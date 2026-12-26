> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar ni considerar vigente sin validación por
> un profesional de protección de datos. Este texto describe con precisión lo que el sistema hace hoy,
> que es la materia prima de esa revisión, pero no sustituye la redacción legal.

# Política de privacidad de DocentRate

_Última revisión técnica: 22 de diciembre de 2026._

## 1. Responsable del tratamiento
[A completar: razón social, NIF, dirección, contacto del Delegado de Protección de Datos si aplica.]

## 2. Datos que tratamos

- **Email institucional:** uso exclusivo para autenticación y para acreditar la condición de
  estudiante. En el alta se comprueba que el dominio pertenece a una universidad registrada y se envía
  un enlace de verificación de un solo uso, válido 24 horas; la cuenta no puede iniciar sesión hasta
  abrirlo. Nunca se expone públicamente ni se incluye en ninguna respuesta de la API (`User::$email`
  no lleva grupo de serialización, y hay un test que lo comprueba contra las respuestas reales).
- **Universidad:** se deduce del dominio del correo y se usa para permitir reseñar solo en ella. No hay alias ni nombre de usuario: el autor de una
  reseña no aparece en público de ninguna forma.
- **Contraseña:** almacenada como hash. Se exige un mínimo de 12 caracteres y se rechazan las que
  aparecen en filtraciones públicas conocidas.
- **Reseñas:** puntuaciones, respuestas de opción cerrada sobre la asignatura y etiquetas elegidas de
  un catálogo cerrado, más el curso académico. No contiene texto libre. Se publican sin autor y
  sin fecha, desde la primera; si hay pocas, el docente podría deducir quién las ha escrito, y se avisa antes
  de publicar. La vinculación con la
  cuenta se conserva internamente, para que su autor pueda gestionarla y para moderar.
- **«Útil»:** qué reseñas marca cada usuario. En público solo se ve el total.
- **Réplica del profesor:** texto acordado con él y publicado por la administración, con su fecha y el
  administrador que lo publicó (este último, solo de uso interno).
- **Denuncias:** se pueden enviar sin cuenta. Motivo, contenido señalado y, si se facilitan, una
  explicación y un correo de contacto. Son privados: la explicación solo la lee la administración, y el
  correo se usa únicamente para el acuse y para comunicar la decisión. En público solo se indica que el
  contenido tiene una denuncia pendiente, nunca quién la puso, cuándo, cuántas hay ni por qué.
- **Solicitudes de derechos y de réplica:** tipo, nombre y correo de quien las presenta, cómo encontrar sus
  datos, si confirmó el correo y su mensaje, también privado. Con cuenta, se une a ella y no se copia el correo.
- **Huella de docentes suprimidos:** un código irreversible (HMAC) del nombre y la universidad, que
  impide volver a publicar a quien pidió su supresión sin conservar su nombre.
- **Direcciones IP:** se usan de forma transitoria como clave de los límites de frecuencia
  (registro, login, recuperación de contraseña, denuncias, solicitudes). No se guardan junto a ningún
  contenido publicado, ni junto a las denuncias o las solicitudes de derechos.

## 3. Base legal
- Cuenta de usuario y autenticación: ejecución de una relación contractual (términos de uso).
- Publicación de reseñas nominales: interés legítimo, ver [LIA](lia-review-nominal.md) (pendiente de
  cierre jurídico).

## 4. Conservación

- **Cuentas:** hasta que la persona se da de baja. La baja es autoservicio desde los ajustes de la
  cuenta y es inmediata: sus reseñas dejan de mostrarse y de contar en la nota de los profesores y el registro de usuario se anonimiza (el email se sustituye por un valor sin
  significado, se borran la universidad y el contacto de sus denuncias, la contraseña queda inutilizable
  y la sesión se invalida). La fila no se
  elimina físicamente porque el histórico de moderación —denuncias resueltas, decisiones tomadas— la
  referencia, y borrarla dejaría sin rastro por qué se retiró un contenido.
- **Contenido suprimido por solicitud de un profesor:** las reseñas asociadas se borran lógicamente,
  sus réplicas se eliminan y el nombre del profesor se sustituye y se borra de denuncias y
  solicitudes. De la solicitud solo se conservan el tipo, las fechas y quién acreditó la identidad.
- [A completar tras revisión jurídica: plazo de conservación del texto y el contacto de las denuncias
  resueltas, y de las solicitudes que no son de supresión.]
- [A completar tras revisión jurídica: plazos de cuentas inactivas, logs y copias de seguridad.]

## 5. Derechos de las personas interesadas

Acceso, rectificación, supresión, oposición, portabilidad y limitación.

- **Usuarios registrados:** acceso y portabilidad (descarga con contraseña), cambio de contraseña y supresión
  de la cuenta desde la propia aplicación, sin intermediarios.
- **Profesores reseñados y terceros:** formulario público de solicitud, con confirmación del correo y
  verificación de identidad antes de resolver. Ver el [SLA de ejercicio de derechos](rights-exercise-sla.md).

## 6. Destinatarios y transferencias
[A completar: proveedores de hosting/email, ¿transferencias fuera del EEE?]

## 7. Seguridad

- Autenticación con JWT de vida corta; el token de refresco viaja en una cookie `HttpOnly` que el
  JavaScript de la aplicación nunca lee, es de un solo uso y se invalida al cerrar sesión o darse de
  baja.
- Contraseñas con hash, mínimo de 12 caracteres y comprobación contra filtraciones conocidas.
- Anonimato del autor por diseño: el email no es serializable y las reseñas públicas no llevan ningún dato
  de su autor ni el momento en que se escribieron.
- Límites de frecuencia en login, registro, recuperación de contraseña, publicación de reseñas,
  denuncias y solicitudes de derechos.
- En producción: TLS obligatorio, HSTS, cabeceras de seguridad y CSP tanto en la API como en la
  aplicación web, y copias de seguridad cifradas con retención definida.

---

**Estado:** borrador técnico actualizado al comportamiento real del sistema. Pendiente de redacción
legal completa y firma de validación antes de publicarse.
