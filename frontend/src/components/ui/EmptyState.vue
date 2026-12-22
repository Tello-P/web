<script setup lang="ts">
defineProps<{ title: string }>()
</script>

<template>
  <div class="max-w-reading">
    <div class="mb-5 flex gap-2 [--dot:1.25rem]" aria-hidden="true"><span v-for="i in 5" :key="i" class="dot dot-missing" /></div>
    <h2 class="text-heading font-bold">{{ title }}</h2>
    <div class="mt-2 font-reading text-reading"><slot /></div>
    <div v-if="$slots.actions" class="mt-5 flex flex-wrap gap-3"><slot name="actions" /></div>
  </div>
</template>
