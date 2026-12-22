<script setup lang="ts">
/** Fila de puntos, uno por estudiante. En filas de veinte, para poder contarla. Decorativa: la cifra va siempre escrita al lado. */
defineProps<{ filled: number; hollow?: number; missing?: number }>()
</script>

<template>
  <span class="flex max-w-[calc(20*(var(--dot)+3px))] flex-wrap gap-[3px]" aria-hidden="true">
    <span v-for="i in filled" :key="`f${i}`" class="dot" />
    <span v-for="i in hollow ?? 0" :key="`h${i}`" class="dot dot-hollow" />
    <span v-for="i in missing ?? 0" :key="`m${i}`" class="dot dot-missing" />
  </span>
</template>
