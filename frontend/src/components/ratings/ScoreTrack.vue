<script setup lang="ts">
import { MEASURES } from '../../utils/ratings'
import type { Measure } from '../../types/ratings'

/** La nota de una reseña: un punto en su sitio del 1 al 10. En columna se comparan de un vistazo. */
const { short } = defineProps<{ measure: Measure; score: number; short?: string }>()
</script>

<template>
  <div>
    <p class="flex items-baseline justify-between gap-2 text-note">
      <span>{{ short ?? MEASURES[measure].label }}</span>
      <span class="font-bold tabular-nums">{{ score }}<span class="sr-only"> de 10</span></span>
    </p>
    <span class="mt-1 grid h-3 grid-cols-10 items-center justify-items-center" aria-hidden="true">
      <span v-for="n in 10" :key="n" :class="n === score ? 'dot [--dot:12px]' : 'size-1 rounded-full bg-petrol-tint'" />
    </span>
  </div>
</template>
