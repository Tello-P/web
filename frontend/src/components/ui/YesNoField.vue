<script setup lang="ts">
import ChoiceField from './ChoiceField.vue'

/** `null` es «sin contestar», nunca «no». */
defineProps<{ label: string }>()
const model = defineModel<boolean | null>({ default: null })
const options = [{ value: true, text: 'Sí' }, { value: false, text: 'No' }]
</script>

<template>
  <ChoiceField v-model="model" optional :label="label" :options="options" />
</template>
