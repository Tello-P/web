<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import IconSeal from '~icons/ph/seal-check-fill'
import type { TeacherReply } from '../../types/ratings'
import { formatDate } from '../../utils/ratings'

/** Texto plano del docente, publicado por el administrador. Nunca con v-html. */
const { reply } = defineProps<{ reply: TeacherReply; professor: string }>()
const id = useId()
// En pantalla ancha se lee entera; en móvil, mil caracteres son dos pantallas.
const LONG = 700
const long = computed(() => reply.text.length > LONG)
const open = ref(false)
</script>

<template>
  <section :aria-labelledby="`${id}-title`" class="rounded-panel bg-petrol-wash p-5 sm:p-7">
    <h3 :id="`${id}-title`" class="text-lead font-bold">Respuesta de {{ professor }}</h3>
    <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-0.5 text-note text-ink-soft">
      <span class="inline-flex items-center gap-1.5 font-semibold text-petrol"><IconSeal aria-hidden="true" />Identidad comprobada</span>
      <span>Publicada el {{ formatDate(reply.date) }}</span>
    </p>
    <p
      :id="`${id}-text`"
      :class="['mt-4 max-w-[62ch] font-reading text-reading break-words whitespace-pre-line', { 'max-sm:line-clamp-8 print:line-clamp-none': long && !open }]"
    >{{ reply.text }}</p>
    <button v-if="long" type="button" class="link mt-2 min-h-11 font-semibold sm:hidden" :aria-expanded="open" :aria-controls="`${id}-text`" @click="open = !open">
      {{ open ? 'Mostrar menos' : 'Leer la respuesta completa' }}
    </button>
  </section>
</template>
