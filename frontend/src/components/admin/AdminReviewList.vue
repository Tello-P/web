<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { moderate } from '../../api/admin'
import type { AdminReview } from '../../types/admin'
import { statusLabel } from '../../utils/admin'
import BaseButton from '../ui/BaseButton.vue'
import SelectField from '../ui/SelectField.vue'
import AdminAction from './AdminAction.vue'
import BanAction from './BanAction.vue'
import ReviewContent from './ReviewContent.vue'

/** Todas las reseñas de un docente, también las ocultas y las de cuentas suspendidas. */
const { reviews, reload } = defineProps<{ reviews: AdminReview[]; reload: () => Promise<void> }>()

const PAGE = 10
const subject = ref('')
const show = ref<'all' | 'published' | 'hidden' | 'banned'>('all')
const shown = ref(PAGE)
watch([subject, show], () => { shown.value = PAGE })

const subjects = computed(() => {
  const names = new Map(reviews.map((r) => [r.subject.id, r.subject.name]))
  return [{ value: '', text: 'Todas' }, ...[...names].map(([value, text]) => ({ value, text }))]
})
const found = computed(() => reviews.filter((r) =>
  (!subject.value || r.subject.id === subject.value)
  && (show.value === 'all' || (show.value === 'banned' ? r.author.isBanned : r.status === show.value))))

async function setHidden(review: AdminReview, hidden: boolean) {
  await moderate('review', review.id, hidden ? 'hide' : 'restore')
  await reload()
  if (hidden) return 'Reseña oculta: ya no se ve ni cuenta en la nota.'
  return review.author.isBanned ? 'Reseña restaurada, pero no se verá mientras su cuenta siga suspendida.' : 'Reseña restaurada: vuelve a verse y a contar en la nota.'
}
</script>

<template>
  <div class="mt-3 grid max-w-reading gap-4 sm:grid-cols-2">
    <SelectField v-if="subjects.length > 2" v-model="subject" label="Asignatura" :options="subjects" />
    <SelectField
      v-model="show" label="Mostrar"
      :options="[{ value: 'all', text: 'Todas' }, { value: 'published', text: 'Publicadas' }, { value: 'hidden', text: 'Ocultas' }, { value: 'banned', text: 'De cuentas suspendidas' }]"
    />
  </div>
  <p class="mt-3 text-note text-ink-soft" role="status">{{ found.length === 1 ? '1 reseña' : `${found.length} reseñas` }}</p>
  <ul class="mt-2">
    <li v-for="r in found.slice(0, shown)" :key="r.id" data-row tabindex="-1" class="pb-3" :aria-label="`Reseña de ${r.subject.name}, ${statusLabel(r.status, 'review').toLowerCase()}`">
      <ReviewContent :review="r" show-subject />
      <div class="flex flex-wrap items-center gap-x-5">
        <strong v-if="r.status === 'hidden'" class="font-bold">Oculta</strong>
        <AdminAction :label="r.status === 'hidden' ? 'Restaurar' : 'Ocultar'" variant="quiet" :run="() => setHidden(r, r.status !== 'hidden')" />
        <BanAction :account="r.author" :reload="reload" />
      </div>
    </li>
  </ul>
  <BaseButton v-if="found.length > shown" variant="secondary" class="mt-3" @click="shown += PAGE">Ver más</BaseButton>
</template>
