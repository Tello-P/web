<script setup lang="ts">
import { computed, ref } from 'vue'
import { MIN_REVIEWS } from '../../utils/ratings'
import BaseButton from '../ui/BaseButton.vue'
import FewReviewsNotice from './FewReviewsNotice.vue'
import ScoreFigure from './ScoreFigure.vue'

/** Enseña cuánto se mueve la media con pocas reseñas. Notas inventadas, y se dice. */
const MADE_UP = [7, 8, 5, 8, 6, 9, 7, 8, 7, 4, 8, 9, 6, 7, 10, 8, 7, 3, 8, 6]
const START = 1
const count = ref(START)
const score = computed(() => {
  const values = MADE_UP.slice(0, count.value)
  return {
    average: values.reduce((a, b) => a + b, 0) / values.length,
    distribution: Array.from({ length: 10 }, (_, i) => values.filter((v) => v === i + 1).length),
  }
})
</script>

<template>
  <div class="flex flex-col rounded-panel bg-petrol-wash p-5 sm:min-h-[27rem] sm:p-8">
    <p class="text-note text-ink-soft">Asignatura inventada, notas inventadas</p>
    <div class="mt-5 flex-1" aria-live="polite">
      <ScoreFigure wide measure="global" :score="score" :count="count" />
      <FewReviewsNotice class="mt-5" :count="count" :min="MIN_REVIEWS" />
    </div>
    <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2">
      <BaseButton :disabled="count === MADE_UP.length" @click="count++">Añadir una reseña</BaseButton>
      <button v-if="count > START" type="button" class="link min-h-11 font-semibold" @click="count = START">Volver a empezar</button>
    </div>
  </div>
</template>
