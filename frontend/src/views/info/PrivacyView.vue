<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
import PendingValue from '../../components/info/PendingValue.vue'
import { legal } from '../../config/legal'
</script>

<template>
  <InfoPage draft title="Privacidad" lead="Qué datos usamos, para qué y cómo pedirnos que dejemos de hacerlo.">
    <h2>Quién responde</h2>
    <p><PendingValue :value="legal.ownerName" what="nombre o razón social del titular" />. Contacto: <PendingValue :value="legal.contactEmail" what="correo de contacto" />. Delegado de protección de datos: <PendingValue :value="legal.dpoContact" what="si hace falta y quién es" />.</p>

    <h2>Si tienes cuenta</h2>
    <ul>
      <li><strong>Correo de la universidad:</strong> para entrar y comprobar que estudias allí. No sale en la web ni lo ve quien administra.</li>
      <li><strong>Universidad:</strong> se deduce del correo. Sirve para que solo reseñes en la tuya.</li>
      <li><strong>Contraseña:</strong> guardamos un resumen cifrado, no la contraseña. Al elegirla comprobamos que no aparezca en filtraciones conocidas.</li>
      <li><strong>Tus reseñas y los «Útil»:</strong> en público salen sin autor ni fecha. Por dentro siguen unidas a tu cuenta, para que puedas cambiarlas y para poder moderar. Si una asignatura tiene muy pocas, tu docente podría imaginar cuál es la tuya.</li>
    </ul>
    <p>Lo que contestas en el formulario se guarda en tu navegador mientras tengas abierta la pestaña, para que no lo pierdas. Se borra al publicar, al salir o al cerrarla.</p>

    <h2>Si das clase</h2>
    <p>Publicamos tu nombre, tu universidad, las asignaturas que das y el resumen de las reseñas. Si respondes, también tu texto y su fecha. La base es el interés legítimo de los estudiantes en informarse sobre la docencia, y está pendiente de validación jurídica. Puedes <RouterLink to="/para-docentes">oponerte, corregir o pedir que se borre</RouterLink>.</p>

    <h2>Si nos escribes</h2>
    <p>De una denuncia guardamos el motivo, lo que expliques y tu correo si lo das. De una solicitud, tu nombre, tu correo y tu mensaje. Es privado y solo se usa para atenderla.</p>

    <h2>Dirección IP y cookies</h2>
    <p>Usamos la dirección IP un momento, para frenar abusos. No la guardamos junto a reseñas, denuncias ni solicitudes.</p>
    <p>Hay una sola cookie, la que mantiene tu sesión abierta durante 30 días. No hay analítica, publicidad ni recursos de terceros.</p>

    <h2>Cuánto tiempo</h2>
    <ul>
      <li>Tu cuenta, hasta que te des de baja en <RouterLink to="/settings">Mi cuenta</RouterLink>. Entonces se borran el correo y la universidad y tus reseñas dejan de verse.</li>
      <li>Denuncias y solicitudes ya resueltas: <PendingValue :value="legal.retentionReports" what="plazo de conservación" />.</li>
      <li>Cuentas sin uso: <PendingValue :value="legal.retentionInactiveAccounts" what="plazo" />.</li>
      <li>Registros técnicos y copias de seguridad: <PendingValue :value="legal.retentionLogsAndBackups" what="plazo" />.</li>
    </ul>

    <h2>Con quién se comparten</h2>
    <p>Alojamiento: <PendingValue :value="legal.hostingProvider" what="proveedor" />. Envío de correo: <PendingValue :value="legal.emailProvider" what="proveedor" />. Fuera del Espacio Económico Europeo: <PendingValue :value="legal.transfersOutsideEea" what="si hay transferencias" />.</p>

    <h2>Tus derechos</h2>
    <p>Acceso, rectificación, supresión, oposición, portabilidad y limitación. Con cuenta, descarga tus datos o date de baja en <RouterLink to="/settings">Mi cuenta</RouterLink>. En los demás casos, empieza por <RouterLink to="/tus-datos">Tus datos</RouterLink>: antes de darte nada comprobamos que eres tú, y contestamos en un mes como máximo. También puedes reclamar ante la <a href="https://www.aepd.es/">Agencia Española de Protección de Datos</a>.</p>
  </InfoPage>
</template>
