<script setup lang="ts">
import { onMounted } from 'vue'
import { listReviewsOf } from '../../api/admin'
import { searchProfessors } from '../../api/professors'
import { useLoad } from '../../composables/useLoad'
import type { AdminReview } from '../../types/admin'
import LoadState from './LoadState.vue'
import ReviewContent from './ReviewContent.vue'

/**
 * El contenido de la reseña denunciada. La cola no dice de qué docente es, solo
 * «Reseña sobre {nombre}»: se busca por ese nombre y, dentro, por su id.
 */
const { id, summary } = defineProps<{ id: string; summary: string }>()

async function find(): Promise<AdminReview> {
  const name = summary.replace(/^Reseña sobre /, '')
  for (const professor of (await searchProfessors(name)).filter((p) => p.fullName === name)) {
    const review = (await listReviewsOf(professor.id)).find((r) => r.id === id)
    if (review) return review
  }
  throw new Error('No aparece')
}
const { data, loading, error, reload } = useLoad(find, 'No se ha podido cargar lo que dice la reseña.')
onMounted(reload)
</script>

<template>
  <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
    <ReviewContent :review="data!" />
  </LoadState>
</template>
