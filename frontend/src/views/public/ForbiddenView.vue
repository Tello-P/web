<script setup lang="ts">
import BaseButton from '../../components/ui/BaseButton.vue'
</script>

<template>
  <div class="page pt-10 pb-24 sm:pt-16">
    <h1 class="text-name font-extrabold tracking-[-0.025em]">Esta zona es del equipo de moderación</h1>
    <p class="mt-4 max-w-reading font-reading text-reading">Tu cuenta no tiene acceso. Si deberías tenerlo, sal y entra con la otra cuenta, o escríbenos desde <RouterLink class="link" to="/contacto">Contacto</RouterLink>.</p>
    <BaseButton class="mt-7" to="/">Volver a la portada</BaseButton>
  </div>
</template>
