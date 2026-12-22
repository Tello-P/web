<script setup lang="ts">
import type { AdminReview } from '../../types/admin'
import ReviewRow from '../review/ReviewRow.vue'

/** Lo que dice una reseña, igual que en la ficha, y lo que solo ve el administrador. */
defineProps<{ review: AdminReview; showSubject?: boolean }>()
</script>

<template>
  <div class="@container">
    <ul><ReviewRow :review="{ ...review, likeCount: 0 }" preview :show-subject="showSubject" /></ul>
    <p class="-mt-2 text-note text-ink-soft">
      Editada por última vez el {{ review.updatedAt.split('-').reverse().join('/') }}. La escribió una
      <RouterLink class="link" :to="{ name: 'admin-people', query: { cuenta: review.author.id } }">cuenta con {{ review.author.reviewCount === 1 ? 'una reseña' : `${review.author.reviewCount} reseñas` }}</RouterLink><strong v-if="review.author.isBanned" class="text-ink">, suspendida</strong>.
    </p>
  </div>
</template>
