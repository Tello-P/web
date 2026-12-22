<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue'
import InlineForm from './InlineForm.vue'
import { adminError } from '../../utils/admin'
import FieldError from '../ui/FieldError.vue'

/** «Editar» que se convierte en formulario y vuelve, sin perder el foco. */
const { start, label = 'Editar' } = defineProps<{
  label?: string
  about: string
  /** Prepara los campos; puede pedirlos al servidor. */
  start: () => void | Promise<void>
  run: () => Promise<string>
  check: () => boolean
  conflict?: string
}>()
const editing = ref(false)
const error = ref('')
const root = useTemplateRef<HTMLElement>('root')
const focus = async (selector: string) => { await nextTick(); root.value?.querySelector<HTMLElement>(selector)?.focus() }

async function open() {
  error.value = ''
  try {
    await start()
    editing.value = true
    await focus('input')
  } catch (e) {
    error.value = adminError(e, 'No se han podido cargar los datos. Inténtalo de nuevo.')
  }
}
async function close() {
  editing.value = false
  await focus('button')
}
</script>

<template>
  <div ref="root" :class="editing ? 'max-w-reading basis-full' : 'contents'">
    <button v-if="!editing" type="button" class="link inline-flex min-h-11 items-center" :aria-label="`${label}: ${about}`" @click="open">{{ label }}</button>
    <InlineForm v-else label="Guardar" cancellable :run="run" :check="check" :conflict="conflict" @done="close" @cancel="close"><slot /></InlineForm>
    <div v-if="error" role="alert" class="basis-full"><FieldError :text="error" /></div>
  </div>
</template>
