<script setup lang="ts">
import type { Measure, ScoreSummary, YearSpan } from '../../types/ratings'
import { describeSpread, formatScore, MEASURES, MIN_REVIEWS } from '../../utils/ratings'
import DotPlot from './DotPlot.vue'
import ProvenanceLine from './ProvenanceLine.vue'

/** Una nota con su reparto y su procedencia. Nunca la media sola. */
const { measure, score, wide = false } = defineProps<{
  measure: Measure
  score: ScoreSummary
  count: number
  years?: YearSpan | null
  wide?: boolean
  combined?: boolean
}>()
</script>

<template>
  <figure :class="wide ? 'grid gap-x-10 gap-y-5 md:grid-cols-[13rem_1fr] md:items-end' : 'flex flex-col gap-4'">
    <figcaption>
      <h3 class="text-body font-semibold">{{ MEASURES[measure].label }}</h3>
      <p :class="['mt-1 font-bold tracking-tight whitespace-nowrap', wide ? 'text-figure' : 'text-title']">
        {{ formatScore(score.average) }}<span class="text-heading font-normal tracking-normal text-ink-soft">{{ '\u00a0/\u00a010' }}</span>
      </p>
      <ProvenanceLine class="mt-1.5" :count="count" :years="years" :combined="combined" />
      <p v-if="count >= MIN_REVIEWS" class="mt-2 text-note">{{ describeSpread(score.distribution) }}</p>
    </figcaption>
    <DotPlot
      :class="{ 'mt-auto': !wide }"
      :distribution="score.distribution" :average="score.average"
      :low="MEASURES[measure].low" :high="MEASURES[measure].high"
    />
  </figure>
</template>
