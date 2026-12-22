<script setup lang="ts">
import IconWarning from '~icons/ph/warning-circle-fill'

defineProps<{ text: string }>()
</script>

<template>
  <p class="mt-2 flex items-start gap-1.5 text-note font-semibold text-fault">
    <IconWarning class="mt-px" aria-hidden="true" />{{ text }}
  </p>
</template>
