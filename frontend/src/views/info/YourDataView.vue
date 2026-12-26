<script setup lang="ts">
import DataRequestForm from '../../components/info/DataRequestForm.vue'
import InfoPage from '../../components/info/InfoPage.vue'
</script>

<template>
  <InfoPage title="Tus datos" lead="Puedes verlos, corregirlos, llevártelos o pedir que los borremos. Comprobamos siempre que eres tú.">
    <h2>Si tienes cuenta</h2>
    <p>Hazlo desde <RouterLink to="/settings">Mi cuenta</RouterLink>: ahí descargas todo lo que guardamos sobre ti y puedes darte de baja, al momento. Tus reseñas las cambias o las borras en <RouterLink to="/mis-resenas">Mis reseñas</RouterLink>.</p>
    <h2>Si das clase</h2>
    <p>Pide lo que necesites sobre tu ficha en <RouterLink to="/para-docentes#solicitud">Para docentes</RouterLink>.</p>
    <h2>Si no eres ninguna de las dos cosas</h2>
    <p>Por ejemplo, porque denunciaste algo sin cuenta y dejaste tu correo. Usa este formulario. Contestamos en un mes como máximo.</p>
    <template #after>
      <section class="mt-10 max-w-reading" aria-label="Solicitud"><DataRequestForm subject="other" /></section>
    </template>
  </InfoPage>
</template>
