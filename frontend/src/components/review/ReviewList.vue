<script lang="ts">
export type ReviewSort = 'useful' | 'recent'
</script>

<script setup lang="ts">
import { computed, useId, useTemplateRef, watch } from 'vue'
import type { PublicReview } from '../../types/ratings'
import BaseButton from '../ui/BaseButton.vue'
import LoadError from '../ui/LoadError.vue'
import LoadingNote from '../ui/LoadingNote.vue'
import SelectField from '../ui/SelectField.vue'
import ReviewRow from './ReviewRow.vue'

/** Reseñas una a una, debajo del resumen. Solo con 5 o más en la asignatura. */
const { reviews, total, subjects = [], step = 10 } = defineProps<{
  reviews: PublicReview[]
  total: number
  /** Con varias asignaturas a la vez, permite quedarse con una. */
  subjects?: { id: string; name: string }[]
  /** Cuántas añade el botón. */
  step?: number
  loading?: boolean
  /** Ha fallado la última carga. */
  failed?: boolean
}>()
const emit = defineEmits<{ more: []; useful: [PublicReview]; report: [PublicReview]; edit: [PublicReview] }>()
const sort = defineModel<ReviewSort>('sort', { default: 'useful' })
const subject = defineModel<string>('subject', { default: '' })
const id = useId()
const list = useTemplateRef('list')
const left = computed(() => total - reviews.length)

// Al ampliar, el foco pasa a la primera reseña nueva y no se pierde con el botón.
let firstNew: number | null = null
function more() {
  firstNew = reviews.length
  emit('more')
}
watch(() => reviews.length, () => {
  if (firstNew === null) return
  const next = list.value?.children[firstNew] as HTMLElement | undefined
  firstNew = null
  next?.setAttribute('tabindex', '-1')
  next?.focus({ preventScroll: true })
}, { flush: 'post' })
</script>

<template>
  <section :aria-labelledby="id">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4 pb-5">
      <div>
        <h3 :id="id" class="text-heading font-bold">Reseña a reseña</h3>
        <p class="mt-1 text-note text-ink-soft">No decimos quién escribe ni cuándo, solo el curso.</p>
      </div>
      <div class="flex flex-wrap gap-3 print:hidden">
        <SelectField v-if="subjects.length > 1" v-model="subject" label="Asignatura" :options="[{ value: '', text: 'Todas' }, ...subjects.map((s) => ({ value: s.id, text: s.name }))]" />
        <SelectField v-model="sort" label="Ordenar por" :options="[{ value: 'useful', text: 'Más útiles' }, { value: 'recent', text: 'Curso más reciente' }]" />
      </div>
    </div>
    <LoadError v-if="failed && !reviews.length" text="No se han podido cargar las reseñas." class="border-t border-line pt-6" @retry="emit('more')" />
    <LoadingNote v-else-if="loading && !reviews.length" class="border-t border-line py-6" />
    <ol ref="list" class="@container">
      <ReviewRow
        v-for="r in reviews" :key="r.publicId" :review="r" :show-subject="subjects.length > 1 && !subject"
        @useful="emit('useful', r)" @report="emit('report', r)" @edit="emit('edit', r)"
      />
    </ol>
    <div v-if="reviews.length" class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-line pt-5">
      <BaseButton v-if="left > 0" variant="secondary" class="print:hidden" :loading="loading" @click="more">Ver {{ Math.min(left, step) }} más</BaseButton>
      <p class="text-note text-ink-soft tabular-nums" aria-live="polite">{{ left > 0 ? `Ves ${reviews.length} de ${total}` : `Has visto las ${total}` }}</p>
      <p v-if="failed" role="alert" class="text-note font-semibold text-fault">No se han podido cargar más. Vuelve a intentarlo.</p>
    </div>
  </section>
</template>
