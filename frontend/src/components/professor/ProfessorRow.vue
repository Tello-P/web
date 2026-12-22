<script setup lang="ts">
import type { Rating } from '../../types/api'
import { plural } from '../../utils/ratings'

/** Docente en un listado. Sin nota: la nota se lee en su ficha, con su reparto. */
defineProps<{ professor: { id: string; fullName: string; rating?: Rating | null }; detail?: string }>()
</script>

<template>
  <li>
    <RouterLink :to="`/professors/${professor.id}`" class="block rounded-panel bg-petrol-wash px-5 py-4 transition-colors duration-150 hover:bg-petrol-tint sm:flex sm:items-baseline sm:justify-between sm:gap-6">
      <span class="min-w-0">
        <span class="block text-lead font-bold">{{ professor.fullName }}</span>
        <span v-if="detail" class="block text-note text-ink-soft">{{ detail }}</span>
      </span>
      <span class="block shrink-0 text-note text-ink-soft tabular-nums">{{ professor.rating ? `${plural(professor.rating.reviewCount, 'reseña', 'reseñas')} en total` : 'Aún sin resumen' }}</span>
    </RouterLink>
  </li>
</template>
