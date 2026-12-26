<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
import PendingValue from '../../components/info/PendingValue.vue'
import { legal } from '../../config/legal'
</script>

<template>
  <InfoPage title="Contacto" lead="Casi todo se resuelve antes por su propio camino.">
    <ul>
      <li>Hay un dato mal en una ficha o quieres denunciar una reseña: usa «Avísanos» o «Denunciar» en la propia ficha.</li>
      <li>Das clase y quieres responder, corregir u oponerte: <RouterLink to="/para-docentes">Para docentes</RouterLink>.</li>
      <li>Quieres ver, corregir o borrar tus datos: <RouterLink to="/tus-datos">Tus datos</RouterLink>.</li>
      <li>Falta un docente, una asignatura o un grado: <RouterLink to="/contribute">propón que lo añadamos</RouterLink>.</li>
      <li>No puedes entrar: <RouterLink to="/reset-password">recupera la contraseña</RouterLink>.</li>
    </ul>
    <h2>Para lo demás</h2>
    <p>Por ejemplo, si tu universidad no está o no estás conforme con una decisión de moderación.</p>
    <p>Correo: <a v-if="legal.contactEmail" :href="`mailto:${legal.contactEmail}`">{{ legal.contactEmail }}</a><PendingValue v-else :value="null" what="correo de contacto" />.</p>
  </InfoPage>
</template>
