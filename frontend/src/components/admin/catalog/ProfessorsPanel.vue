<script setup lang="ts">
import { computed, onScopeDispose, ref, watch } from 'vue'
import { createCatalogItem, listCatalog } from '../../../api/admin'
import { searchProfessors } from '../../../api/professors'
import { useLoad } from '../../../composables/useLoad'
import type { Professor, ProfessorSearchResult } from '../../../types/api'
import { nameError, pendingFirst, statusLabel } from '../../../utils/admin'
import TextField from '../../ui/TextField.vue'
import EditItem from '../EditItem.vue'
import InlineForm from '../InlineForm.vue'
import LoadState from '../LoadState.vue'
import ModerationActions from '../ModerationActions.vue'
import CatalogFilter from './CatalogFilter.vue'
import CatalogRow from './CatalogRow.vue'
import DeleteAction from './DeleteAction.vue'

const university = defineModel<string>('university', { required: true })
const query = ref('')
const searching = computed(() => query.value.trim() !== '')

// Por nombre busca en todas las universidades; si no, lista la elegida.
const { data, loading, error, reload } = useLoad(async (): Promise<(Professor | ProfessorSearchResult)[]> => {
  if (searching.value) return searchProfessors(query.value.trim())
  return university.value ? listCatalog('professors', { 'professorSubjects.subject.degree.university': university.value }) : []
}, 'No se han podido cargar los docentes.')
const professors = computed(() => (searching.value ? data.value ?? [] : pendingFirst(data.value ?? [])))

let timer: ReturnType<typeof setTimeout> | undefined
watch(university, () => { data.value = null; void reload() }, { immediate: true })
watch(query, () => {
  clearTimeout(timer)
  timer = setTimeout(reload, 250)
})
onScopeDispose(() => clearTimeout(timer))

const name = ref('')
const nameMissing = ref('')
function check() {
  nameMissing.value = nameError(name.value)
  return !nameMissing.value
}
async function add() {
  const created = await createCatalogItem('professors', { fullName: name.value.trim() })
  name.value = ''
  query.value = created.fullName
  return `Añadido y publicado: ${created.fullName}. Asócialo a sus asignaturas desde «Vínculos».`
}
</script>

<template>
  <div class="mt-5 max-w-reading"><TextField v-model="query" type="search" label="Buscar por nombre" hint="Enseña los diez más parecidos, de cualquier universidad." autocomplete="off" /></div>
  <CatalogFilter v-if="!searching" v-model:university="university" class="mt-4" :depth="1" />
  <details class="mt-4 max-w-reading">
    <summary class="link min-h-11 content-center font-semibold">Añadir un docente</summary>
    <InlineForm label="Añadir docente" class="mt-2 mb-4" :check="check" :run="add">
      <div class="min-w-0 flex-1"><TextField v-model="name" label="Nombre y apellidos" hint="Búscalo antes por si ya está." maxlength="255" autocomplete="off" :error="nameMissing" /></div>
    </InlineForm>
  </details>
  <LoadState v-if="searching || university" :loading="loading" :error="error" :ready="!!data" @retry="reload">
    <p v-if="!professors.length && !loading" class="mt-5 text-ink-soft">{{ searching ? 'No hay ninguno con ese nombre.' : 'Esta universidad no tiene docentes.' }}</p>
    <ul class="mt-5">
      <CatalogRow v-for="p in professors" :key="p.id" :name="p.fullName" :status="statusLabel(p.status)" :detail="'subjectNames' in p ? p.subjectNames.join(', ') : ''">
        <template #name><RouterLink class="link" :to="{ name: 'admin-professor', params: { id: p.id } }">{{ p.fullName }}</RouterLink></template>
        <!-- Ocultar o rechazar una ficha publicada se hace desde ella, viendo sus reseñas. -->
        <ModerationActions v-if="p.status !== 'published'" :id="p.id" type="professor" :name="p.fullName" :status="p.status" :reload="reload" />
        <EditItem :id="p.id" type="professor" :about="p.fullName" :reload="reload" />
        <DeleteAction :id="p.id" kind="professors" :name="p.fullName" text="No se puede deshacer. Si tiene asignaturas o denuncias no se borrará: oculta la ficha." :reload="reload" />
      </CatalogRow>
    </ul>
  </LoadState>
</template>
