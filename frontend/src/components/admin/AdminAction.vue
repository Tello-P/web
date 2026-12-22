<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useOutcome } from '../../composables/useOutcome'
import { adminError } from '../../utils/admin'
import BaseButton from '../ui/BaseButton.vue'
import BaseDialog from '../ui/BaseDialog.vue'
import FieldError from '../ui/FieldError.vue'

/**
 * Un botón que hace algo en el servidor. `run` devuelve en qué ha quedado, para
 * anunciarlo. Con `confirm`, pregunta antes diciendo la consecuencia: solo para
 * lo que no tiene vuelta atrás o avisa a alguien.
 */
const { label, about = '', run, check = undefined, variant = 'secondary', confirm = undefined, conflict = undefined } = defineProps<{
  label: string
  run: () => Promise<string>
  /** Antes de nada: si devuelve false, no sigue. */
  check?: () => boolean
  variant?: 'primary' | 'secondary' | 'quiet'
  confirm?: { title: string; text: string; points?: string[] }
  /** Qué decir si choca con otra cosa en la base de datos. */
  conflict?: string
  /** A qué se refiere, para quien no ve la fila. */
  about?: string
}>()
const name = computed(() => (about ? `${label}: ${about}` : label))
const outcome = useOutcome()
const busy = ref(false)
const error = ref('')
const open = ref(false)
// «Aprueba antes el grado» deja de ser verdad en cuanto se aprueba.
watch(outcome, () => { error.value = '' })
const trigger = useTemplateRef<HTMLElement>('trigger')

function start() {
  error.value = ''
  if (check && !check()) return
  if (confirm) open.value = true
  else void go()
}

async function go() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  outcome.value = ''
  // El botón, o su fila entera, puede desaparecer: el foco sigue por al lado.
  const row = trigger.value?.closest('[data-row]')
  const next = [row, row?.nextElementSibling, row?.previousElementSibling, document.querySelector('h1')]
  try {
    const result = await run()
    open.value = false
    outcome.value = result
    await nextTick()
    await nextTick()
    if (!document.activeElement || document.activeElement === document.body) {
      next.find((el): el is HTMLElement => !!el?.isConnected && el.hasAttribute('tabindex'))?.focus()
    }
  } catch (e) {
    error.value = adminError(e, 'No se ha podido hacer. Inténtalo de nuevo.', conflict)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <span ref="trigger" class="contents">
    <button
      v-if="variant === 'quiet'" type="button" :aria-label="name" :aria-disabled="busy || undefined"
      class="link inline-flex min-h-11 items-center aria-disabled:opacity-60" @click="start"
    >{{ label }}</button>
    <BaseButton v-else :variant="variant" :aria-label="name" :loading="busy && !open" @click="start">{{ label }}</BaseButton>
    <span v-if="error && !open" role="alert" class="basis-full"><FieldError :text="error" /></span>
    <BaseDialog v-if="confirm" v-model:open="open" :title="confirm.title" :description="confirm.text">
      <ul v-if="confirm.points" class="list-disc space-y-1.5 pl-5 text-body"><li v-for="p in confirm.points" :key="p">{{ p }}</li></ul>
      <div v-if="error" role="alert"><FieldError :text="error" /></div>
      <div class="mt-6 flex flex-wrap gap-3">
        <BaseButton :loading="busy" @click="go">{{ label }}</BaseButton>
        <BaseButton variant="secondary" @click="open = false">Cancelar</BaseButton>
      </div>
    </BaseDialog>
  </span>
</template>
