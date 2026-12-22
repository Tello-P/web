<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue'
import { useOutcome } from '../../composables/useOutcome'
import { adminError } from '../../utils/admin'
import BaseButton from '../ui/BaseButton.vue'
import FieldError from '../ui/FieldError.vue'

/** Formulario corto en su sitio: valida, envía, cuenta en qué ha quedado y lleva el foco al fallo. */
const { run, check, conflict = 'Ya existe otro igual.' } = defineProps<{
  label: string
  run: () => Promise<string>
  /** Rellena los errores de los campos y dice si se puede enviar. */
  check: () => boolean
  conflict?: string
  cancellable?: boolean
}>()
const emit = defineEmits<{ done: []; cancel: [] }>()
const outcome = useOutcome()
const busy = ref(false)
const error = ref('')
const form = useTemplateRef<HTMLFormElement>('form')

async function submit() {
  if (busy.value) return
  error.value = ''
  if (!check()) {
    await nextTick()
    form.value?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus()
    return
  }
  busy.value = true
  outcome.value = ''
  try {
    outcome.value = await run()
    emit('done')
  } catch (e) {
    error.value = adminError(e, 'No se ha podido guardar. Inténtalo de nuevo.', conflict)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form ref="form" novalidate class="flex flex-wrap items-start gap-x-4 gap-y-3" @submit.prevent="submit" @keydown.esc="cancellable && emit('cancel')">
    <slot />
    <div class="flex basis-full flex-wrap gap-3">
      <BaseButton type="submit" :variant="cancellable ? 'primary' : 'secondary'" :loading="busy">{{ label }}</BaseButton>
      <BaseButton v-if="cancellable" variant="secondary" @click="emit('cancel')">Cancelar</BaseButton>
    </div>
    <div v-if="error" role="alert" class="basis-full"><FieldError :text="error" /></div>
  </form>
</template>
