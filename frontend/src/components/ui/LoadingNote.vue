<script setup lang="ts">
/** Aparece solo si la carga tarda: por debajo de 400 ms, un aviso distrae más que ayuda. */
defineProps<{ text?: string }>()
</script>

<template>
  <p role="status" class="appear-late flex items-center gap-3 text-ink-soft">
    <span class="flex gap-1.5 [--dot:0.625rem]" aria-hidden="true">
      <span v-for="i in 3" :key="i" class="dot animate-pulse" :style="{ animationDelay: `${i * 160}ms` }" />
    </span>
    {{ text ?? 'Cargando…' }}
  </p>
</template>
