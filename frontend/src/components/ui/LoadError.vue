<script setup lang="ts">
import BaseButton from './BaseButton.vue'

/** Algo no ha cargado: qué ha pasado y cómo seguir. */
defineProps<{ text?: string }>()
defineEmits<{ retry: [] }>()
</script>

<template>
  <div role="alert" class="max-w-reading">
    <p class="text-lead font-bold">{{ text ?? 'No se ha podido cargar.' }}</p>
    <p class="mt-1 text-ink-soft">Puede ser tu conexión o un fallo nuestro. No has perdido nada.</p>
    <BaseButton class="mt-4" variant="secondary" @click="$emit('retry')">Volver a intentarlo</BaseButton>
  </div>
</template>
