<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { deleteReview, listMyReviews } from '../../api/reviews'
import ReviewBody from '../../components/review/ReviewBody.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import BaseDialog from '../../components/ui/BaseDialog.vue'
import EmptyState from '../../components/ui/EmptyState.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import { useLatest } from '../../composables/useLatest'
import type { OwnReview } from '../../types/api'
import { errorMessage } from '../../utils/errors'
import { idOf } from '../../utils/iri'
import { academicYear, formatDate } from '../../utils/ratings'
import { isWithdrawn, WITHDRAWN } from '../../utils/reviews'

const { items, loading, error, load } = useLatest(listMyReviews, 'No se han podido cargar tus reseñas.')
onMounted(() => load(undefined))

const target = ref<OwnReview | null>(null)
const deleting = ref(false)
const deleteError = ref('')
const deleted = ref('')
const heading = useTemplateRef('heading')

function ask(review: OwnReview) {
  deleteError.value = ''
  target.value = review
}

async function remove() {
  const review = target.value!
  deleting.value = true
  deleteError.value = ''
  try {
    await deleteReview(review.id)
    items.value = items.value.filter((r) => r.id !== review.id)
    deleted.value = review.subject.name
    target.value = null
    await nextTick()
    heading.value?.focus()
  } catch (e) {
    deleteError.value = errorMessage(e, 'No se ha podido borrar. Vuelve a intentarlo.')
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <h1 ref="heading" tabindex="-1" class="text-name font-extrabold tracking-[-0.025em]">Mis reseñas</h1>
    <p class="mt-3 max-w-reading font-reading text-reading">Esta lista solo la ves tú. En público, nada dice que sean tuyas.</p>
    <NoticeBox v-if="deleted" tone="done" class="mt-6 max-w-reading">Tu reseña de {{ deleted }} está borrada y ya no cuenta.</NoticeBox>

    <LoadingNote v-if="loading" class="mt-10" />
    <LoadError v-else-if="error" class="mt-10" :text="error" @retry="load(undefined)" />
    <EmptyState v-else-if="!items.length" class="mt-12" title="Todavía no hay ninguna">
      <p>Busca una asignatura que hayas cursado. Con tres notas basta.</p>
      <template #actions><BaseButton to="/browse">Buscar una asignatura</BaseButton></template>
    </EmptyState>

    <ul v-else class="mt-8">
      <li v-for="r in items" :key="r.id" class="grid gap-x-12 gap-y-4 border-t border-line py-7 md:grid-cols-[16rem_1fr]">
        <div>
          <h2 class="text-lead font-bold"><template v-if="isWithdrawn(r)">{{ r.subject.name }}</template><RouterLink v-else class="hover:underline" :to="`/professors/${r.professor.id}?asignatura=${idOf(r.professorSubject)}`">{{ r.subject.name }}</RouterLink></h2>
          <p>{{ r.professor.fullName }}</p>
          <p class="mt-1 text-note text-ink-soft">Curso {{ academicYear(r.academicYear) }}. Última edición, {{ formatDate(r.updatedAt) }}.</p>
        </div>
        <div class="@container min-w-0">
          <NoticeBox v-if="isWithdrawn(r)" class="mb-5" title="Eliminada">{{ WITHDRAWN[r.availability] }} Tu reseña ya no se ve ni cuenta, y no se puede editar.</NoticeBox>
          <NoticeBox v-else-if="r.availability === 'pending'" class="mb-5" title="Pendiente de aprobar">Contará cuando aprobemos la ficha o la asignatura.</NoticeBox>
          <NoticeBox v-if="r.status === 'hidden'" class="mb-5" title="Retirada por moderación">No se ve ni cuenta en la nota. Si crees que es un error, escríbenos desde <RouterLink class="link" to="/contacto">Contacto</RouterLink>.</NoticeBox>
          <ReviewBody :review="r" />
          <div class="mt-3 flex gap-6">
            <RouterLink v-if="!isWithdrawn(r)" class="link inline-flex min-h-11 items-center font-semibold" :to="{ name: 'review-edit', params: { id: r.id } }" :aria-label="`Editar la reseña de ${r.subject.name}`">Editar</RouterLink>
            <button type="button" class="link min-h-11 font-semibold" :aria-label="`Borrar la reseña de ${r.subject.name}`" @click="ask(r)">Borrar</button>
          </div>
        </div>
      </li>
    </ul>

    <BaseDialog :open="target !== null" :title="`¿Borrar tu reseña de ${target?.subject.name}?`" :description="target?.status === 'hidden' ? 'No se puede deshacer, y no podrás escribir otra de esta asignatura.' : target && isWithdrawn(target) ? 'La quitamos de esta lista. No se puede deshacer.' : 'Dejará de verse y de contar en la nota. No se puede deshacer, pero podrás escribir otra.'" @update:open="target = null">
      <NoticeBox v-if="deleteError" tone="error" class="mb-5">{{ deleteError }}</NoticeBox>
      <div class="flex flex-wrap gap-3">
        <BaseButton :loading="deleting" @click="remove">Borrar reseña</BaseButton>
        <BaseButton variant="secondary" @click="target = null">Conservarla</BaseButton>
      </div>
    </BaseDialog>
  </div>
</template>
