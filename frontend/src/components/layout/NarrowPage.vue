<script setup lang="ts">
/** Página de una sola tarea: entrar, registrarse, recuperar la contraseña. */
defineProps<{ title: string }>()
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <div class="max-w-md">
      <h1 class="text-name font-extrabold tracking-[-0.025em]">{{ title }}</h1>
      <slot />
    </div>
  </div>
</template>
