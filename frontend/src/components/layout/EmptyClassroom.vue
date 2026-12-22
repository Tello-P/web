<script setup lang="ts">
/** Un aula vista desde arriba: asientos vacíos y uno ocupado, el de quien mira. */
const rows = [5, 7, 9, 11, 13]
const seats = rows.flatMap((n, r) => {
  const radius = 92 + r * 34
  return Array.from({ length: n }, (_, i) => {
    const angle = ((i / (n - 1)) - 0.5) * 2.25
    return { x: 250 + radius * Math.sin(angle), y: 24 + radius * Math.cos(angle), you: r === 3 && i === 7 }
  })
})
</script>

<template>
  <svg viewBox="0 0 500 268" fill="none" aria-hidden="true" class="w-full">
    <rect x="212" y="18" width="76" height="22" rx="5" class="fill-petrol" />
    <circle
      v-for="(s, i) in seats" :key="i" :cx="s.x" :cy="s.y" :r="s.you ? 11 : 10"
      :class="s.you ? 'fill-you stroke-ink' : 'stroke-edge'" :stroke-width="s.you ? 2.5 : 1.5" :stroke-dasharray="s.you ? undefined : '3.5 3'"
    />
  </svg>
</template>
