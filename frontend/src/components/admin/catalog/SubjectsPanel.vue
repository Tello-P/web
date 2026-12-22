<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { createCatalogItem, listCatalog } from '../../../api/admin'
import { useLoad } from '../../../composables/useLoad'
import { nameError, pendingFirst, statusLabel, yearError } from '../../../utils/admin'
import TextField from '../../ui/TextField.vue'
import EditItem from '../EditItem.vue'
import InlineForm from '../InlineForm.vue'
import LoadState from '../LoadState.vue'
import ModerationActions from '../ModerationActions.vue'
import CatalogFilter from './CatalogFilter.vue'
import CatalogRow from './CatalogRow.vue'
import DeleteAction from './DeleteAction.vue'

const university = defineModel<string>('university', { required: true })
const degree = defineModel<string>('degree', { required: true })
const { data, loading, error, reload } = useLoad(
  () => (degree.value ? listCatalog('subjects', { degree: degree.value }) : Promise.resolve([])), 'No se han podido cargar las asignaturas.',
)
watch(degree, () => { data.value = null; void reload() }, { immediate: true })
// La API las da por nombre; por curso se parecen más al plan de estudios.
const subjects = computed(() => pendingFirst([...(data.value ?? [])].sort((a, b) => a.year - b.year)))

const form = reactive({ name: '', year: '1' })
const errors = ref({ name: '', year: '' })
function check() {
  errors.value = { name: nameError(form.name), year: yearError(form.year) }
  return !errors.value.name && !errors.value.year
}
async function add() {
  const created = await createCatalogItem('subjects', { name: form.name.trim(), year: Number(form.year), degree: `/api/degrees/${degree.value}` })
  form.name = ''
  await reload()
  return `Añadida y publicada: ${created.name}.`
}
</script>

<template>
  <CatalogFilter v-model:university="university" v-model:degree="degree" class="mt-5" :depth="2" />
  <template v-if="degree">
    <InlineForm label="Añadir asignatura" class="mt-5 max-w-reading" :check="check" :run="add">
      <div class="min-w-0 flex-[1_1_16rem]"><TextField v-model="form.name" label="Asignatura nueva" maxlength="255" :error="errors.name" /></div>
      <div class="w-40"><TextField v-model="form.year" label="Curso" type="number" min="1" max="6" :error="errors.year" /></div>
    </InlineForm>
    <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
      <p v-if="!subjects.length" class="mt-5 text-ink-soft">Este grado no tiene asignaturas.</p>
      <ul class="mt-5">
        <CatalogRow v-for="s in subjects" :key="s.id" :name="s.name" :detail="`Curso ${s.year}`" :status="statusLabel(s.status, 'subject')">
          <ModerationActions :id="s.id" type="subject" :name="s.name" :status="s.status" :reload="reload" />
          <EditItem :id="s.id" type="subject" :about="s.name" :reload="reload" />
          <DeleteAction :id="s.id" kind="subjects" :name="s.name" text="No se puede deshacer. Si tiene docentes o denuncias no se borrará: retírala." :reload="reload" />
        </CatalogRow>
      </ul>
    </LoadState>
  </template>
</template>
