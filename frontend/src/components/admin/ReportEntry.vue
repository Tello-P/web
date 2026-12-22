<script setup lang="ts">
import { computed, ref } from 'vue'
import { resolveReport } from '../../api/admin'
import type { QueueReport, ReportTarget } from '../../types/admin'
import { formatMoment, REASONS } from '../../utils/admin'
import AdminAction from './AdminAction.vue'
import NoteField from './NoteField.vue'

/** Una denuncia pendiente: por qué, el texto privado y las decisiones posibles. */
const { report, target, status = 'published', gone = false, reload } = defineProps<{
  report: QueueReport
  target: ReportTarget
  /** Estado de lo denunciado: si ya no es público, dar la razón no retira nada más. */
  status?: string
  /** Reseña que su autor ya ha borrado: se da la razón sin nada que retirar, que es lo que admite la API. */
  gone?: boolean
  reload: () => Promise<void>
}>()
const note = ref('')

/** Una reseña no se corrige; en una asignatura o un grado, dar la razón nunca retira nada. */
const correctable = computed(() => target !== 'review')
const withdrawable = computed(() => target === 'review' || target === 'professor')

const OUTCOMES = {
  uphold: { professor: 'Denuncia aceptada. La ficha del docente está oculta.', review: 'Denuncia aceptada. La reseña está oculta y ya no cuenta en la nota.' },
  correct: 'Denuncia aceptada: el dato ya está bien y no se retira nada.',
  dismiss: 'Denuncia desestimada. El contenido se queda como estaba.',
}

async function decide(action: keyof typeof OUTCOMES) {
  await resolveReport(report.id, gone && action === 'uphold' ? 'correct' : action, note.value)
  await reload()
  if (gone && action === 'uphold') return 'Denuncia aceptada. La reseña ya estaba borrada.'
  return action === 'uphold' ? OUTCOMES.uphold[target as 'professor' | 'review'] : OUTCOMES[action]
}
</script>

<template>
  <li class="rounded-panel bg-petrol-wash p-4">
    <p class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5">
      <strong class="font-bold">{{ REASONS[report.reason] }}</strong>
      <span class="text-note text-ink-soft">{{ formatMoment(report.createdAt) }}</span>
    </p>
    <p v-if="report.text" class="mt-1 max-w-[70ch] break-words whitespace-pre-line">{{ report.text }}</p>
    <p v-else class="mt-1 text-note text-ink-soft">Sin explicación.</p>
    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
      <AdminAction v-if="correctable" label="Ya lo he corregido" :about="REASONS[report.reason]" :run="() => decide('correct')" />
      <AdminAction
        v-if="withdrawable" label="Dar la razón" :about="REASONS[report.reason]" :run="() => decide('uphold')"
        :confirm="target === 'professor' && status === 'published' ? {
          title: '¿Ocultar la ficha del docente?',
          text: 'Dar la razón retira la ficha entera, con todas sus reseñas. Si solo hay un dato mal, corrígelo y pulsa «Ya lo he corregido».',
          points: ['Podrás restaurarla desde la página del docente.', 'Si quien denunció dejó un correo, le diremos que tenía razón.'],
        } : undefined"
      />
      <AdminAction label="Desestimar" :about="REASONS[report.reason]" :run="() => decide('dismiss')" />
      <NoteField v-model="note" :about="REASONS[report.reason]" hint="Solo la ven los administradores. No se envía a nadie." />
    </div>
  </li>
</template>
