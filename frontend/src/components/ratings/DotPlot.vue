<script setup lang="ts">
import { computed } from 'vue'
import { formatScore, plural } from '../../utils/ratings'

/**
 * Reparto de notas del 1 al 10. Un punto es un estudiante y mide siempre lo
 * mismo: con pocas reseñas el gráfico es pequeño a propósito. Solo encoge
 * cuando una columna no cabe. No enlazar nunca un punto con una reseña.
 */
const { distribution, average, low, high } = defineProps<{
  distribution: number[]
  average?: number
  low: string
  high: string
}>()

// Puntos por fila de columna. Tres de 8 px caben en una columna a 320 px.
const SIZES = [{ dot: 14, gap: 2 }, { dot: 12, gap: 2 }, { dot: 8, gap: 1 }]
const perRow = computed(() => {
  const tallest = Math.max(...distribution)
  return tallest <= 14 ? 1 : tallest <= 32 ? 2 : 3
})
const size = computed(() => SIZES[perRow.value - 1])
</script>

<template>
  <div>
    <div aria-hidden="true" :style="{ '--dot': `${size.dot}px` }">
      <div class="grid grid-cols-10 items-end border-b-[1.5px] border-ink pb-1">
        <div
          v-for="(n, i) in distribution" :key="i"
          class="mx-auto flex flex-wrap-reverse content-start justify-center"
          :style="{ width: `${perRow * (size.dot + size.gap)}px`, gap: `${size.gap}px` }"
        >
          <span v-for="j in n" :key="j" class="dot animate-land" :style="{ animationDelay: `${i * 9}ms` }" />
        </div>
      </div>
      <div v-if="average != null" class="relative h-2">
        <span class="absolute top-0 -ml-[7px] border-x-[7px] border-b-8 border-x-transparent border-b-ink" :style="{ left: `${(average - 0.5) * 10}%` }" />
      </div>
      <div class="mt-0.5 grid grid-cols-10 text-center text-note text-ink-soft tabular-nums">
        <span v-for="n in 10" :key="n">{{ n }}</span>
      </div>
      <div class="flex justify-between text-note text-ink-soft"><span>{{ low }}</span><span>{{ high }}</span></div>
    </div>
    <ul class="sr-only">
      <template v-for="(n, i) in distribution" :key="i"><li v-if="n">Nota {{ i + 1 }}: {{ plural(n, 'estudiante', 'estudiantes') }}</li></template>
      <li v-if="average != null">Media: {{ formatScore(average) }}</li>
    </ul>
  </div>
</template>
