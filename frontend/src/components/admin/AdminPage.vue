<script setup lang="ts">
import { provide, ref } from 'vue'
import IconCheck from '~icons/ph/check-circle-fill'
import IconX from '~icons/ph/x-bold'
import { OUTCOME } from '../../composables/useOutcome'

/** Marco de las páginas de administración: título y qué ha pasado con la última acción. */
defineProps<{ title: string }>()

const outcome = ref('')
provide(OUTCOME, outcome)
</script>

<template>
  <div class="page pt-8 pb-20">
    <h1 tabindex="-1" class="text-title font-extrabold break-words">{{ title }}</h1>
    <div class="mt-2"><slot /></div>
    <div role="status" class="sticky bottom-3 z-30 mt-8">
      <div v-if="outcome" class="flex max-w-reading items-start gap-3 rounded-panel bg-ink p-2 pl-4 text-body text-paper [--focus:var(--color-you)]">
        <IconCheck class="mt-3" aria-hidden="true" />
        <p class="min-w-0 flex-1 py-2.5 break-words">{{ outcome }}</p>
        <button type="button" class="grid size-11 shrink-0 place-items-center rounded-full hover:bg-petrol-deep" aria-label="Cerrar aviso" @click="outcome = ''"><IconX aria-hidden="true" /></button>
      </div>
    </div>
  </div>
</template>
