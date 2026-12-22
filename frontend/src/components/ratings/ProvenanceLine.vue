<script setup lang="ts">
import type { YearSpan } from '../../types/ratings'
import { plural, yearSpan } from '../../utils/ratings'

/**
 * Quién, cuántos y cuándo. Va debajo de toda cifra. Al sumar asignaturas se
 * cuentan reseñas y no estudiantes: una persona puede haber cursado dos.
 */
defineProps<{ count: number; years?: YearSpan | null; combined?: boolean }>()
</script>

<template>
  <p class="text-note text-ink-soft">
    <template v-if="combined">{{ plural(count, 'reseña', 'reseñas') }} de estudiantes verificados</template>
    <template v-else>{{ plural(count, 'estudiante verificado', 'estudiantes verificados') }}</template><template v-if="years">, {{ yearSpan(years) }}</template>
  </p>
</template>
