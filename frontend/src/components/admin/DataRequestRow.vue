<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { advanceDataRequest, getCatalogItem } from '../../api/admin'
import { useLoad } from '../../composables/useLoad'
import type { DataRequest, DataRequestAction } from '../../types/admin'
import { daysLeft, REQUEST_TYPES } from '../../utils/admin'
import { formatDate, plural } from '../../utils/ratings'
import AdminAction from './AdminAction.vue'
import NoteField from './NoteField.vue'
import ProfessorPicker from './ProfessorPicker.vue'

const { request: r, reload } = defineProps<{ request: DataRequest; reload: () => Promise<void> }>()

const open = computed(() => r.status === 'pending' || r.status === 'in_review')
const verified = computed(() => r.identityVerifiedAt != null)
const fromAccount = computed(() => r.subject === 'account')
const confirmed = computed(() => r.emailConfirmedAt != null)
const isTeacher = computed(() => r.subject === 'professor')
/** Pista para acreditar la identidad. El correo solo prueba que el buzón es suyo. */
const email = computed(() => {
  const at = r.institutionalEmail
  if (!at) return 'No es de ninguna universidad que tengamos.'
  const group = { student: 'de estudiante', alumni: 'de antiguo alumno', staff: 'de personal' }[at.kind]
  return `Es un correo ${group} de ${at.university}.${isTeacher.value && r.professor && !at.matchesProfessor ? ' No es la universidad de la ficha.' : ''}`
})
const withdraws = computed(() => isTeacher.value && (r.type === 'supresion' || r.type === 'oposicion'))

const { data: professor, error: professorError, reload: loadProfessor } = useLoad(
  async () => (r.professor ? await getCatalogItem('professors', r.professor) : null), 'no se ha podido cargar.',
)
watch(() => r.professor, loadProfessor, { immediate: true })

const picked = ref('')
const picking = ref(false)
const showPicker = computed(() => open.value && (picking.value || (isTeacher.value && !r.professor && r.status === 'in_review')))
const note = ref(r.resolutionNote ?? '')

const deadline = computed(() => {
  const days = daysLeft(r.slaDeadline)
  if (days < 0) return `Venció el ${formatDate(r.slaDeadline)}`
  if (days === 0) return 'Vence hoy'
  return `${days === 1 ? 'Queda' : 'Quedan'} ${plural(days, 'día', 'días')}, hasta el ${formatDate(r.slaDeadline)}`
})
const STATUS = { pending: 'Sin empezar', in_review: 'En revisión', resolved: 'Resuelta', rejected: 'Rechazada' }

/** Qué toca hacer a mano antes de cerrarla. */
const TASK = {
  acceso: 'Envíale por correo los datos que tenemos sobre su persona y después ciérrala.',
  rectificacion: 'Corrige los datos en su ficha o en el catálogo y después ciérrala.',
  replica: 'Acuerda el texto con el docente, publícalo desde su ficha y después cierra la petición. Cerrarla no publica nada.',
  oposicion: 'Al resolverla se retira la ficha.',
  supresion: 'Al resolverla se borran su nombre, su ficha y sus reseñas.',
}
const task = computed(() => (isTeacher.value ? TASK[r.type]
  : fromAccount.value ? 'Haz lo que pide y contéstale en la nota: es lo que recibirá en el correo de su cuenta, que tú no ves.'
    : r.type === 'supresion' ? 'Al resolverla se borran su correo y lo que escribió en denuncias y solicitudes cerradas.'
      : r.type === 'acceso' ? TASK.acceso : 'Haz lo que pide, escríbele y después ciérrala.'))
const missing = computed(() => {
  if (!confirmed.value) return 'Falta que abra el enlace que le enviamos para confirmar su correo. Podría haberlo escrito otra persona.'
  if (!verified.value) return 'Antes de resolverla tienes que verificar su identidad.'
  if (withdraws.value && !r.professor && !picked.value) return 'Elige antes la ficha que hay que retirar.'
  return ''
})
const sheet = computed(() => (picked.value ? 'la ficha que has elegido' : professor.value ? `la ficha de ${professor.value.fullName}` : 'la ficha asociada'))

const FINAL = 'Una solicitud cerrada no se puede reabrir.'
const resolution = computed(() => (!isTeacher.value && r.type !== 'acceso' ? {
  label: 'Marcar resuelta', title: '¿Has hecho ya lo que pide?',
  text: fromAccount.value ? 'Le enviamos un correo con lo que hayas escrito en la nota.' : 'Le decimos por correo que está resuelta.',
  points: [...(r.type === 'supresion' ? ['Se borran sus datos de contacto: ese correo es el último.'] : []), FINAL], done: 'Solicitud resuelta.',
} : {
  supresion: {
    label: 'Suprimir y resolver', title: '¿Suprimir la ficha para siempre?', text: `Se va a borrar ${sheet.value}. No se puede deshacer.`,
    points: ['Se borran sus reseñas y sus respuestas, y su nombre desaparece de la web.', 'Nadie podrá volver a proponer a esta persona en su universidad.', 'También se borran sus datos de contacto: el correo que le llega ahora es el último.'],
    done: 'Solicitud resuelta: la ficha y sus reseñas están borradas.',
  },
  oposicion: {
    label: 'Retirar y resolver', title: '¿Retirar la ficha?', text: `Se va a retirar ${sheet.value}. No se podrá volver a publicar.`,
    points: ['Sus reseñas y sus respuestas dejan de verse y no se admiten nuevas.', 'Le decimos por correo que ya está hecho.'],
    done: 'Solicitud resuelta: la ficha ya no es pública.',
  },
  replica: {
    label: 'Cerrar la petición', title: '¿Cerrar la petición?', text: 'No publica ningún texto: eso se hace desde la ficha del docente.',
    points: ['Le decimos por correo que la hemos cerrado con lo hablado.', FINAL], done: 'Petición de respuesta cerrada.',
  },
  rectificacion: {
    label: 'Marcar resuelta', title: '¿Has corregido ya los datos?', text: 'Le vamos a decir por correo que están corregidos.', points: [FINAL], done: 'Solicitud de corrección resuelta.',
  },
  acceso: {
    label: 'Marcar resuelta', title: '¿Le has enviado ya sus datos?', text: 'Le vamos a decir por correo que los recibe aparte.', points: [FINAL], done: 'Solicitud de acceso resuelta.',
  },
}[r.type]))

async function act(action: DataRequestAction, outcome: string) {
  await advanceDataRequest(r.id, action, { professorId: picked.value, note: note.value === r.resolutionNote ? '' : note.value })
  picked.value = ''
  picking.value = false
  await reload()
  return outcome
}
</script>

<template>
  <li data-row tabindex="-1" class="grid gap-x-8 gap-y-3 border-t border-line py-5 lg:grid-cols-[1fr_17rem]" :aria-label="`${REQUEST_TYPES[r.type]}, ${r.requesterName}`">
    <div class="min-w-0">
      <h3 class="text-lead font-bold">{{ REQUEST_TYPES[r.type] }}</h3>
      <p class="mt-0.5 break-words">{{ r.requesterName }}<template v-if="r.requesterEmail">, <a class="link" :href="`mailto:${r.requesterEmail}`">{{ r.requesterEmail }}</a></template></p>
      <p v-if="r.account" class="mt-0.5 text-note text-ink-soft">Enviada desde <RouterLink class="link" :to="{ name: 'admin-people', query: { cuenta: r.account.split('/').pop() } }">esta cuenta</RouterLink>. Su correo no se enseña.</p>
      <p v-else-if="r.requesterEmail" class="mt-0.5 text-note text-ink-soft">{{ confirmed ? 'Correo confirmado.' : 'Correo sin confirmar.' }} {{ email }}</p>
      <p v-if="r.about" class="mt-3 break-words"><span class="font-semibold">Cómo encontrar sus datos: </span>{{ r.about }}</p>
      <template v-if="r.requesterMessage">
        <blockquote class="mt-3 max-w-[70ch] rounded-panel bg-petrol-wash p-4 break-words whitespace-pre-line">{{ r.requesterMessage }}</blockquote>
        <p class="mt-1 text-note text-ink-soft">Mensaje privado: no se publica.</p>
      </template>

      <p v-if="isTeacher" class="mt-3 break-words">
        <span class="font-semibold">Ficha: </span>
        <RouterLink v-if="professor" class="link" :to="{ name: 'admin-professor', params: { id: professor.id }, hash: r.type === 'replica' ? '#respuestas' : '' }">{{ professor.fullName }}</RouterLink>
        <span v-else-if="professorError">{{ professorError }}</span>
        <span v-else class="text-ink-soft">{{ r.professor ? 'cargando…' : open ? 'no la indicó' : 'ninguna' }}</span>
        <button v-if="open && r.professor && !picking" type="button" class="link ml-3 min-h-11 text-note" @click="picking = true">Asociar otra ficha</button>
      </p>
      <div v-if="showPicker" class="mt-3">
        <ProfessorPicker v-model="picked" />
        <p v-if="picked" class="mt-1 text-note text-ink-soft">Se guarda con el siguiente paso que des.</p>
      </div>

      <template v-if="r.status === 'in_review'">
        <p class="mt-3 max-w-[70ch]">{{ task }}</p>
        <NoteField v-model="note" class="mt-1" :about="r.requesterName" :hint="fromAccount ? 'Se le envía al resolver o rechazar. Se guarda con el siguiente paso.' : 'Solo la ven los administradores. Se guarda con el siguiente paso.'" />
      </template>
      <p v-else-if="r.resolutionNote" class="mt-2 text-note break-words whitespace-pre-line">Nota interna: {{ r.resolutionNote }}</p>
    </div>

    <div class="flex flex-wrap content-start items-center gap-x-4 gap-y-2">
      <div class="basis-full">
        <p class="font-semibold">{{ STATUS[r.status] }}</p>
        <p v-if="open" :class="['text-note', daysLeft(r.slaDeadline) <= 5 ? 'font-bold' : 'text-ink-soft']">{{ deadline }}</p>
        <p v-else-if="r.resolvedAt" class="text-note text-ink-soft">{{ formatDate(r.resolvedAt) }}</p>
        <p v-if="verified" class="text-note text-ink-soft">Identidad verificada el {{ formatDate(r.identityVerifiedAt!) }}</p>
      </div>
      <AdminAction v-if="r.status === 'pending'" variant="primary" label="Pasar a revisión" :about="r.requesterName" :run="() => act('move_to_in_review', `La solicitud de ${r.requesterName} está en revisión.`)" />
      <template v-if="r.status === 'in_review'">
        <AdminAction
          v-if="!verified && confirmed" variant="primary" label="Verificar identidad" :about="r.requesterName"
          :confirm="{ title: '¿Has comprobado quién es?', text: `Queda registrado que has acreditado la identidad de ${r.requesterName}. No se puede retirar.` }"
          :run="() => act('verify_identity', `Identidad de ${r.requesterName} verificada.`)"
        />
        <p v-if="missing" class="basis-full text-note text-ink-soft">{{ missing }}</p>
        <AdminAction
          v-else variant="primary" :label="resolution.label" :about="r.requesterName"
          :confirm="{ title: resolution.title, text: resolution.text, points: resolution.points }" :run="() => act('resolve', resolution.done)"
        />
        <AdminAction label="Devolver a sin empezar" variant="quiet" :about="r.requesterName" :run="() => act('revert_to_pending', `La solicitud de ${r.requesterName} vuelve a estar sin empezar.`)" />
      </template>
      <AdminAction
        v-if="open" label="Rechazar" :variant="r.status === 'pending' ? 'secondary' : 'quiet'" :about="r.requesterName"
        :confirm="{
          title: '¿Rechazar la solicitud?', text: 'No se puede reabrir.',
          points: fromAccount ? ['Le enviamos lo que hayas escrito en la nota, y que puede reclamar ante la Agencia Española de Protección de Datos.'] : ['Le escribimos que suele ser porque no hemos podido comprobar su identidad, y que puede reclamar ante la Agencia Española de Protección de Datos.', 'Si el motivo es otro, cuéntaselo aparte: la nota interna no se le envía.'],
        }"
        :run="() => act('reject', `Solicitud de ${r.requesterName} rechazada.`)"
      />
    </div>
  </li>
</template>
