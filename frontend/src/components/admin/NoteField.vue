<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue'
import TextField from '../ui/TextField.vue'

/** Nota interna: casi nunca hace falta, así que empieza plegada si está vacía. */
defineProps<{ about: string; hint: string }>()
const model = defineModel<string>({ required: true })
const open = ref(model.value !== '')
const root = useTemplateRef<HTMLElement>('root')

async function show() {
  open.value = true
  await nextTick()
  root.value?.querySelector('textarea')?.focus()
}
</script>

<template>
  <div ref="root" :class="{ 'max-w-reading basis-full': open }">
    <TextField v-if="open" v-model="model" label="Nota interna" optional multiline :hint="hint" />
    <button v-else type="button" class="link min-h-11 text-note" :aria-label="`Añadir nota interna: ${about}`" @click="show">Añadir nota interna</button>
  </div>
</template>
