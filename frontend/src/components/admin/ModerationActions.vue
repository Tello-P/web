<script setup lang="ts">
import { computed } from 'vue'
import { moderate } from '../../api/admin'
import type { ModerableType, ModerationAction } from '../../types/admin'
import type { ProfessorStatus } from '../../types/api'
import AdminAction from './AdminAction.vue'

/** Lo que se puede hacer con algo del catálogo según su tipo y su estado; lo demás daría un 409. */
const { type, id, name, status, reported = false, proposed = false, reload } = defineProps<{
  type: Exclude<ModerableType, 'review'>
  id: string
  name: string
  status: ProfessorStatus
  /** Espera una decisión aunque ya sea público. */
  reported?: boolean
  /** Lo propuso un estudiante: se entera de la decisión. */
  proposed?: boolean
  reload: () => Promise<void>
}>()

const pending = computed(() => status === 'pending')
const isProfessor = computed(() => type === 'professor')
const canApprove = computed(() => pending.value || (status === 'rejected' && !isProfessor.value))
const canReject = computed(() => pending.value || status === 'published')
/** De un docente ya publicado se dice «rechazar»: a diferencia de lo demás, no vuelve. */
const rejectLabel = computed(() => (pending.value || isProfessor.value ? 'Rechazar' : 'Retirar'))

const rejection = computed(() => {
  const forever = 'No se puede deshacer: una ficha rechazada no se puede volver a publicar.'
  const text = pending.value ? {
    professor: forever,
    degree: 'También se rechazan las asignaturas y los docentes que esperan dentro. Podrás aprobarlo más adelante.',
    subject: 'También se rechazan los docentes que esperan en ella. Podrás aprobarla más adelante.',
    professor_subject: 'El docente y la asignatura no cambian: solo se rechaza que la imparta. Podrás aprobarlo más adelante.',
  }[type] : {
    professor: forever,
    degree: 'Deja de verse, con sus asignaturas y sus reseñas, y se rechaza lo que espera dentro. Podrás aprobarlo otra vez.',
    subject: 'Deja de verse, con sus reseñas, y se rechazan los docentes que esperan en ella. Podrás aprobarla otra vez.',
    professor_subject: 'El docente deja de aparecer en esta asignatura, con sus reseñas. Podrás aprobarlo otra vez.',
  }[type]
  const points = [
    ...(isProfessor.value && !pending.value ? ['Si solo quieres retirarla un tiempo, ocúltala.'] : []),
    ...(proposed && pending.value ? ['Le avisaremos por correo a quien lo propuso.'] : []),
    ...(reported ? ['Se cierran sus denuncias, dando la razón a quien las puso.'] : []),
  ]
  return { title: `¿${rejectLabel.value} «${name}»?`, text, points: points.length ? points : undefined }
})

async function act(action: ModerationAction, outcome: string) {
  await moderate(type, id, action)
  await reload()
  return outcome
}
</script>

<template>
  <AdminAction v-if="canApprove" :variant="pending ? 'primary' : 'quiet'" label="Aprobar" :about="name" :run="() => act('approve', `Aprobado: ${name}. Ya es público.`)" />
  <template v-if="isProfessor">
    <AdminAction v-if="reported && status === 'published'" label="Dejar como está" :about="name" :run="() => act('dismiss', `${name} se queda como estaba y sus denuncias quedan desestimadas.`)" />
    <AdminAction v-if="status === 'published'" label="Ocultar la ficha" variant="quiet" :about="name" :run="() => act('hide', `La ficha de ${name} está oculta. Puedes restaurarla cuando quieras.`)" />
    <AdminAction v-if="status === 'hidden'" label="Restaurar la ficha" :about="name" :run="() => act('restore', `La ficha de ${name} vuelve a ser pública.`)" />
  </template>
  <AdminAction v-if="canReject" :label="rejectLabel" :variant="pending ? 'secondary' : 'quiet'" :about="name" :confirm="rejection" :run="() => act('reject', `${rejectLabel === 'Retirar' ? 'Retirado' : 'Rechazado'}: ${name}.`)" />
</template>
