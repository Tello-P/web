<script setup lang="ts">
defineProps<{ title: string }>()
</script>

<template>
  <section class="mt-20">
    <h2 class="mb-7 text-title font-bold tracking-tight">{{ title }}</h2>
    <slot />
  </section>
</template>
