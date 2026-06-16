> **BORRADOR — PENDIENTE DE REVISIÓN JURÍDICA.** No publicar ni considerar vigente sin validación por
> un profesional de protección de datos.

# Política de privacidad de DocentRate

## 1. Responsable del tratamiento
[A completar: razón social, NIF, dirección, contacto del Delegado de Protección de Datos si aplica.]

## 2. Datos que tratamos
- **Email institucional:** uso exclusivo para autenticación y verificación de la condición de
  estudiante universitario. Nunca se expone públicamente ni se incluye en ninguna respuesta de la API
  (ver `User::$email`, sin atributo `#[Groups]`).
- **Username:** alias público, único dato identitario expuesto en reseñas y perfil.
- **Contraseña:** almacenada como hash, nunca en texto plano ni expuesta.
- **Reseñas:** puntuaciones, texto, fecha (truncada a día, sin hora exacta).

## 3. Base legal
- Cuenta de usuario y autenticación: ejecución de una relación contractual (términos de uso).
- Publicación de reseñas nominales: interés legítimo, ver [LIA](lia-review-nominal.md) (pendiente de
  cierre jurídico).

## 4. Conservación
[A completar tras revisión jurídica: plazos de conservación de cuentas inactivas, reseñas, logs.]

## 5. Derechos de las personas interesadas
Acceso, rectificación, supresión, oposición, portabilidad y limitación. Ver [SLA de ejercicio de
derechos](rights-exercise-sla.md).

## 6. Destinatarios y transferencias
[A completar: proveedores de hosting/email, ¿transferencias fuera del EEE?]

## 7. Seguridad
Autenticación JWT, contraseñas con hash, anonimato del autor de reseñas por diseño (ausencia de campo
serializable, no por filtrado post-hoc).

---

**Estado:** borrador técnico generado como parte de I0.4. Pendiente de redacción legal completa y firma
de validación antes de publicarse.
