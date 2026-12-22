<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { createCatalogItem, getCatalogItem, listCatalog } from '../../../api/admin'
import { useLoad } from '../../../composables/useLoad'
import { pendingFirst, statusLabel } from '../../../utils/admin'
import FieldError from '../../ui/FieldError.vue'
import InlineForm from '../InlineForm.vue'
import LoadState from '../LoadState.vue'
import ModerationActions from '../ModerationActions.vue'
import ProfessorPicker from '../ProfessorPicker.vue'
import CatalogFilter from './CatalogFilter.vue'
import CatalogRow from './CatalogRow.vue'

/** Quién da cada asignatura. La API no permite borrar un vínculo: se retira. */
const university = defineModel<string>('university', { required: true })
const degree = defineModel<string>('degree', { required: true })
const subject = defineModel<string>('subject', { required: true })

const { data, loading, error, reload } = useLoad(async () => {
  if (!subject.value) return []
  const links = await listCatalog('professor_subjects', { subject: subject.value })
  return Promise.all(links.map(async (l) => ({ ...l, teacher: await getCatalogItem('professors', l.professor) })))
}, 'No se han podido cargar los docentes de la asignatura.')
watch(subject, () => { data.value = null; void reload() }, { immediate: true })
const links = computed(() => pendingFirst(data.value ?? []))

const picked = ref('')
const missing = ref('')
const pickerKey = ref(0)
function check() {
  missing.value = picked.value ? '' : 'Busca y elige un docente.'
  return !missing.value
}
async function add() {
  await createCatalogItem('professor_subjects', { professor: `/api/professors/${picked.value}`, subject: `/api/subjects/${subject.value}` })
  picked.value = ''
  pickerKey.value++
  await reload()
  return 'Docente asociado a la asignatura.'
}
</script>

<template>
  <CatalogFilter v-model:university="university" v-model:degree="degree" v-model:subject="subject" class="mt-5" :depth="3" />
  <template v-if="subject">
    <InlineForm label="Asociar docente" class="mt-5 max-w-reading" :check="check" :run="add" conflict="Ese docente ya está asociado a esta asignatura.">
      <div class="basis-full">
        <ProfessorPicker :key="pickerKey" v-model="picked" label="Docente que la da" />
        <div v-if="missing && !picked" role="alert"><FieldError :text="missing" /></div>
      </div>
    </InlineForm>
    <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
      <p v-if="!links.length" class="mt-5 text-ink-soft">Nadie la da todavía.</p>
      <ul class="mt-5">
        <CatalogRow v-for="l in links" :key="l.id" :name="l.teacher.fullName" :status="statusLabel(l.status, 'professor_subject')">
          <template #name><RouterLink class="link" :to="{ name: 'admin-professor', params: { id: l.teacher.id } }">{{ l.teacher.fullName }}</RouterLink></template>
          <ModerationActions :id="l.id" type="professor_subject" :name="l.teacher.fullName" :status="l.status" :reload="reload" />
        </CatalogRow>
      </ul>
    </LoadState>
  </template>
</template>
