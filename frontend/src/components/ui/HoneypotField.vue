<script setup lang="ts">
/** Campo trampa: nadie lo ve ni llega a él con el teclado, pero un bot lo rellena. */
const model = defineModel<string>({ default: '' })
</script>

<template>
  <div class="absolute -left-[200vw] size-px overflow-hidden" aria-hidden="true">
    <input v-model="model" type="text" name="website" tabindex="-1" autocomplete="off">
  </div>
</template>
