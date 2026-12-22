<script setup lang="ts">
import IconInfo from '~icons/ph/info'

/**
 * Aviso automático mientras haya una denuncia pendiente. Habla del contenido,
 * nunca del docente, y no dice quién denuncia, cuántas veces ni por qué.
 */
defineProps<{ level: 'page' | 'subject' | 'review' }>()
</script>

<template>
  <p v-if="level === 'review'" class="flex items-start gap-1.5 text-note text-ink-soft">
    <IconInfo class="mt-px" aria-hidden="true" />Alguien ha denunciado este contenido. Puede contener errores.
  </p>
  <div v-else :class="['flex max-w-fit gap-2.5 rounded-control border-[1.5px] border-edge px-4 py-3', level === 'page' ? 'text-body' : 'text-note']">
    <IconInfo class="mt-0.5 text-petrol" aria-hidden="true" />
    <p>
      <strong class="font-semibold">Alguien ha denunciado este contenido. Puede contener errores.</strong>
      <span v-if="level === 'page'" class="block text-ink-soft">Lo estamos revisando. El aviso es automático y no significa que la denuncia sea cierta.</span>
      <span v-else class="block text-ink-soft">Se refiere a los datos de la asignatura o del grado. Lo estamos revisando.</span>
    </p>
  </div>
</template>
