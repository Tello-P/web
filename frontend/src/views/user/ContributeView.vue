<script setup lang="ts">
import { computed, nextTick, reactive, ref, useTemplateRef, watch } from 'vue'
import {
  createDegree, createProfessor, createProfessorSubject, createSubject, listDegreesByUniversity, listSubjectsByDegree, listUniversities,
} from '../../api/professors'
import PendingProposals from '../../components/professor/PendingProposals.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import ChoiceField from '../../components/ui/ChoiceField.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import SelectField from '../../components/ui/SelectField.vue'
import TextField from '../../components/ui/TextField.vue'
import { useLatest } from '../../composables/useLatest'
import { useProfessorSearch } from '../../composables/useProfessorSearch'
import { describeProfessor } from '../../composables/useSiteSearch'
import { useAuthStore } from '../../stores/auth'
import type { CatalogStatus } from '../../types/api'
import { errorMessage } from '../../utils/errors'
import { focusFirstError } from '../../utils/focus'
import { idOf } from '../../utils/iri'

/**
 * Un solo recorrido, de lo general a lo concreto: se elige lo que ya está y se
 * escribe lo que falta. Todo lo que propone un estudiante queda pendiente.
 */
const NEW = 'new'
const auth = useAuthStore()
const isAdmin = auth.hasRole('ROLE_ADMIN')

const universities = useLatest(listUniversities, 'No se han podido cargar las universidades.')
const degrees = useLatest(listDegreesByUniversity, 'No se han podido cargar los grados.')
const subjects = useLatest(listSubjectsByDegree, 'No se han podido cargar las asignaturas.')
const { query: person, results, searching } = useProfessorSearch()

const form = reactive({ university: '', degree: '', degreeName: '', subject: '', subjectName: '', year: '1', professor: null as string | null })
const ready = ref(false)
const loadFailed = ref(false)

async function start() {
  loadFailed.value = false
  try {
    const me = await auth.loadMe()
    // La universidad de la cuenta es la única en la que se puede reseñar.
    if (me.university) form.university = me.university.id
    if (!me.university || isAdmin) await universities.load(undefined)
    ready.value = true
  } catch {
    loadFailed.value = true
  }
}
start()

watch(() => form.university, (id) => {
  Object.assign(form, { degree: '', degreeName: '' })
  if (id) degrees.load(id)
  else degrees.clear()
})
watch(() => form.degree, (id, before) => {
  // Al guardar un grado nuevo, `new` pasa a ser su id: la asignatura escrita se conserva.
  if (before === NEW && saving.value) return
  Object.assign(form, { subject: id === NEW ? NEW : '', subjectName: '' })
  if (id && id !== NEW) subjects.load(id)
  else subjects.clear()
})
watch(person, () => { form.professor = null })

const label = (x: { name: string; status: CatalogStatus }) => (x.status === 'pending' ? `${x.name} (pendiente de aprobar)` : x.name)
const list = (items: { id: string; name: string; status: CatalogStatus }[], none: string, missing: string) =>
  [{ value: '', text: none }, ...items.map((x) => ({ value: x.id, text: label(x) })), { value: NEW, text: missing }]
const people = computed(() => [
  ...results.value.map((p) => ({ value: p.id, text: [p.fullName, describeProfessor(p)].filter(Boolean).join(', ') })),
  { value: NEW, text: results.value.length ? 'Ninguna de estas: es otra persona' : 'Es una persona nueva' },
])
const somethingNew = computed(() => form.degree === NEW || form.subject === NEW)

const tried = ref(false)
const need = (missing: boolean, text: string) => (tried.value && missing ? text : '')
const NAME = /^[\p{L}\p{M}.'\-\s]+$/u
const errors = computed(() => ({
  university: need(!form.university, 'Elige una universidad.'),
  degree: need(!form.degree, 'Elige un grado o di que no está en la lista.'),
  degreeName: need(form.degree === NEW && !form.degreeName.trim(), 'Escribe el nombre del grado.'),
  subject: need(!form.subject, 'Elige una asignatura o di que no está en la lista.'),
  subjectName: need(form.subject === NEW && !form.subjectName.trim(), 'Escribe el nombre de la asignatura.'),
  person: need(!person.value.trim() && !somethingNew.value, 'Escribe el nombre del docente.')
    || need(!!person.value.trim() && !NAME.test(person.value.trim()), 'Escribe solo nombre y apellidos, sin números ni otros signos.'),
  professor: need(!!person.value.trim() && !searching.value && !form.professor, 'Dinos si es una de estas personas o alguien nuevo.'),
}))

interface Done { what: string; name: string; status: CatalogStatus }
const saving = ref(false)
const failure = ref('')
const done = ref<Done[]>([])
const pairId = ref('')
const finished = ref(false)
const root = useTemplateRef<HTMLFormElement>('root')
const heading = useTemplateRef('heading')

// Hasta cuatro peticiones. Lo ya creado sustituye a «nuevo» en el formulario:
// si falla la siguiente, reintentar no lo duplica.
async function propose() {
  if (form.degree === NEW) {
    const made = await createDegree({ name: form.degreeName.trim(), university: `/api/universities/${form.university}` })
    degrees.items.value.push(made)
    done.value.push({ what: 'Grado', name: made.name, status: made.status })
    form.degree = made.id
    await nextTick()
  }
  if (form.subject === NEW) {
    const made = await createSubject({ name: form.subjectName.trim(), year: Number(form.year), degree: `/api/degrees/${form.degree}` })
    subjects.items.value.push(made)
    done.value.push({ what: 'Asignatura', name: made.name, status: made.status })
    form.subject = made.id
  }
  if (!form.professor) return
  const subject = subjects.items.value.find((s) => s.id === form.subject)!.name
  let name = results.value.find((p) => p.id === form.professor)?.fullName ?? person.value.trim()
  if (form.professor === NEW) {
    const made = await createProfessor({ fullName: name })
    name = made.fullName
    done.value.push({ what: 'Docente', name, status: made.status as CatalogStatus })
    form.professor = made.id
  }
  const pair = await createProfessorSubject({ professor: `/api/professors/${form.professor}`, subject: `/api/subjects/${form.subject}` })
  done.value.push({ what: 'Quién la imparte', name: `${name}, en ${subject}`, status: pair.status })
  pairId.value = idOf(pair['@id'])
}

async function submit() {
  tried.value = true
  failure.value = ''
  if (Object.values(errors.value).some(Boolean) || searching.value) {
    await nextTick()
    focusFirstError(root.value)
    return
  }
  saving.value = true
  try {
    await propose()
    finished.value = true
    await nextTick()
    window.scrollTo({ top: 0 })
    heading.value?.focus()
  } catch (e) {
    const saved = done.value.length ? `Ya hemos guardado: ${done.value.map((d) => d.name).join(', ')}. ` : ''
    failure.value = saved + errorMessage(e, 'No se ha podido enviar lo demás. Vuelve a intentarlo.')
  } finally {
    saving.value = false
  }
}

function again() {
  Object.assign(form, { subject: '', subjectName: '', professor: null })
  person.value = ''
  done.value = []
  pairId.value = ''
  tried.value = false
  finished.value = false
}
const waiting = computed(() => done.value.some((d) => d.status === 'pending'))
</script>

<template>
  <div class="page grid items-start gap-x-20 gap-y-16 pt-8 pb-24 sm:pt-12 lg:grid-cols-[minmax(0,38rem)_minmax(0,1fr)]">
    <div v-if="finished">
      <h1 ref="heading" tabindex="-1" class="text-name font-extrabold tracking-[-0.025em]">{{ waiting ? 'Propuesta enviada' : 'Añadido' }}</h1>
      <p v-if="waiting" class="mt-4 max-w-reading font-reading text-reading">Hasta que la aprobemos solo la ves tú. Te avisaremos por correo cuando la revisemos.</p>
      <dl class="mt-8 max-w-reading space-y-4">
        <div v-for="d in done" :key="d.what">
          <dt class="text-note text-ink-soft">{{ d.what }}</dt>
          <dd class="text-lead font-bold">{{ d.name }}<span class="block text-body font-normal text-ink-soft">{{ d.status === 'pending' ? 'Pendiente de aprobar' : 'Publicado' }}</span></dd>
        </div>
      </dl>
      <p v-if="pairId && !isAdmin" class="mt-8 max-w-reading font-reading text-reading">No hace falta esperar para reseñar: tu reseña contará desde que se apruebe.</p>
      <div class="mt-6 flex flex-wrap gap-3">
        <BaseButton v-if="pairId && !isAdmin" :to="`/resenar/${pairId}`">Escribir la reseña</BaseButton>
        <BaseButton variant="secondary" @click="again">Proponer otra cosa</BaseButton>
      </div>
    </div>

    <div v-else>
      <h1 class="text-name font-extrabold tracking-[-0.025em]">Propón lo que falta</h1>
      <p class="mt-4 max-w-reading font-reading text-reading">Elige lo que ya está en la lista y escribe solo lo que no. {{ isAdmin ? 'Lo que añadas se publica al momento.' : 'Lo revisa una persona antes de publicarse.' }}</p>
      <LoadError v-if="loadFailed" class="mt-10" @retry="start" />
      <LoadingNote v-else-if="!ready" class="mt-10" />
      <form v-else ref="root" novalidate class="mt-10 space-y-8" @submit.prevent="submit">
        <SelectField v-if="isAdmin || !auth.me?.university" v-model="form.university" label="Universidad" :error="errors.university || universities.error.value" :options="[{ value: '', text: 'Elige una' }, ...universities.items.value.map((u) => ({ value: u.id, text: u.name }))]" />
        <p v-else><span class="font-semibold">Universidad:</span> {{ auth.me.university.name }}</p>

        <div class="space-y-4">
          <SelectField v-model="form.degree" label="Grado" :disabled="!form.university" :error="errors.degree || degrees.error.value" :options="list(degrees.items.value, 'Elige uno', 'No está en la lista')" />
          <TextField v-if="form.degree === NEW" v-model="form.degreeName" label="Nombre del grado" hint="Completo y como lo escribe la universidad." maxlength="255" :error="errors.degreeName" />
        </div>

        <div class="space-y-4">
          <SelectField v-if="form.degree !== NEW" v-model="form.subject" label="Asignatura" :disabled="!form.degree" :error="errors.subject || subjects.error.value" :options="list(subjects.items.value, 'Elige una', 'No está en la lista')" />
          <div v-if="form.subject === NEW" class="grid gap-4 sm:grid-cols-[1fr_9rem]">
            <TextField v-model="form.subjectName" label="Nombre de la asignatura" maxlength="255" :error="errors.subjectName" />
            <SelectField v-model="form.year" label="Curso" :options="['1', '2', '3', '4', '5', '6'].map((y) => ({ value: y, text: `${y}.º` }))" />
          </div>
        </div>

        <div class="space-y-5">
          <TextField v-model="person" label="Docente" :optional="somethingNew" hint="Nombre y apellidos." maxlength="100" autocomplete="off" :error="errors.person" />
          <LoadingNote v-if="searching" text="Mirando si ya está…" />
          <ChoiceField v-else-if="person.trim()" v-model="form.professor" label="¿Quién es?" :options="people" :error="errors.professor" />
        </div>

        <NoticeBox v-if="failure" tone="error" title="No se ha completado">{{ failure }}</NoticeBox>
        <BaseButton type="submit" :loading="saving">{{ isAdmin ? 'Añadir' : 'Enviar propuesta' }}</BaseButton>
      </form>
    </div>

    <!-- La clave la recarga al terminar una propuesta. Lo de un administrador se publica al momento. -->
    <PendingProposals v-if="!isAdmin" :key="String(finished)" class="lg:mt-3" />
  </div>
</template>
