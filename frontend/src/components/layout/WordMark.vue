<script setup lang="ts">
/** Cinco puntos en campana. El lienzo deja aire: si los círculos tocan el borde, el navegador los recorta. */
</script>

<template>
  <span class="inline-flex items-end gap-2 text-[1.375rem] leading-none font-extrabold tracking-[-0.035em]">
    <svg viewBox="-1 -1 28 28" class="mb-px size-[1.45rem] shrink-0 overflow-visible" fill="currentColor" aria-hidden="true">
      <circle cx="4" cy="22" r="4" /><circle cx="13" cy="22" r="4" /><circle cx="22" cy="22" r="4" />
      <circle cx="13" cy="13" r="4" /><circle cx="13" cy="4" r="4" />
    </svg>
    DocentRate
  </span>
</template>
