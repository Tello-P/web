<script setup lang="ts">
import { ref } from 'vue'
import { resolveReport } from '../../api/admin'
import type { QueueReport, ReportTarget } from '../../types/admin'
import { formatMoment, REASONS } from '../../utils/admin'
import AdminAction from './AdminAction.vue'
import NoteField from './NoteField.vue'

/** Una denuncia pendiente: por qué, el texto privado y las dos decisiones posibles. */
const { report, target, status = 'published', reload } = defineProps<{
  report: QueueReport
  target: ReportTarget
  /** Estado de lo denunciado: si ya no es público, dar la razón no retira nada más. */
  status?: string
  reload: () => Promise<void>
}>()
const note = ref('')

const upheld: Record<ReportTarget, string> = {
  professor: 'Denuncia aceptada. La ficha del docente está oculta.',
  review: 'Denuncia aceptada. La reseña está oculta y ya no cuenta en la nota.',
  subject: 'Denuncia aceptada. La asignatura sigue publicada: corrige sus datos o recházala.',
  degree: 'Denuncia aceptada. El grado sigue publicado: corrige sus datos o recházalo.',
}

async function decide(action: 'uphold' | 'dismiss') {
  await resolveReport(report.id, action, note.value)
  await reload()
  return action === 'uphold' ? upheld[target] : 'Denuncia desestimada. El contenido se queda como estaba.'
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
      <AdminAction
        label="Dar la razón" :about="REASONS[report.reason]" :run="() => decide('uphold')"
        :confirm="target === 'professor' && status === 'published' ? {
          title: '¿Ocultar la ficha del docente?',
          text: 'Dar la razón retira la ficha entera, con todas sus reseñas. Si solo hay un dato mal, corrígelo y desestima la denuncia.',
          points: ['Podrás restaurarla desde la página del docente.', 'Si quien denunció dejó un correo, le diremos que tenía razón.'],
        } : undefined"
      />
      <AdminAction label="Desestimar" :about="REASONS[report.reason]" :run="() => decide('dismiss')" />
      <NoteField v-model="note" :about="REASONS[report.reason]" hint="Solo la ven los administradores. No se envía a nadie." />
    </div>
  </li>
</template>
