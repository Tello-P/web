<script setup lang="ts">
/** Un dato de src/config/legal.ts. Si falta, se ve que falta. */
defineProps<{ value: string | null; what: string }>()
</script>

<template>
  <template v-if="value">{{ value }}</template>
  <mark v-else class="rounded-[0.25rem] border-[1.5px] border-dashed box-decoration-clone border-edge bg-transparent px-1.5 font-ui text-body text-ink-soft">Pendiente: {{ what }}</mark>
</template>
