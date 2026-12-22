<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { createCatalogItem, listCatalog } from '../../../api/admin'
import { useLoad } from '../../../composables/useLoad'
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
const { data, loading, error, reload } = useLoad(
  () => (university.value ? listCatalog('degrees', { university: university.value }) : Promise.resolve([])), 'No se han podido cargar los grados.',
)
watch(university, () => { data.value = null; void reload() }, { immediate: true })
const degrees = computed(() => pendingFirst(data.value ?? []))

const name = ref('')
const nameMissing = ref('')
function check() {
  nameMissing.value = nameError(name.value)
  return !nameMissing.value
}
async function add() {
  const created = await createCatalogItem('degrees', { name: name.value.trim(), university: `/api/universities/${university.value}` })
  name.value = ''
  await reload()
  return `Añadido y publicado: ${created.name}.`
}
</script>

<template>
  <CatalogFilter v-model:university="university" class="mt-5" :depth="1" />
  <template v-if="university">
    <InlineForm label="Añadir grado" class="mt-5 max-w-reading" :check="check" :run="add">
      <div class="min-w-0 flex-1"><TextField v-model="name" label="Grado nuevo" placeholder="Grado en…" maxlength="255" :error="nameMissing" /></div>
    </InlineForm>
    <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
      <p v-if="!degrees.length" class="mt-5 text-ink-soft">Esta universidad no tiene grados.</p>
      <ul class="mt-5">
        <CatalogRow v-for="d in degrees" :key="d.id" :name="d.name" :status="statusLabel(d.status, 'degree')">
          <ModerationActions :id="d.id" type="degree" :name="d.name" :status="d.status" :reload="reload" />
          <EditItem :id="d.id" type="degree" :about="d.name" :reload="reload" />
          <DeleteAction :id="d.id" kind="degrees" :name="d.name" text="No se puede deshacer. Si tiene asignaturas o denuncias no se borrará: retíralo." :reload="reload" />
        </CatalogRow>
      </ul>
    </LoadState>
  </template>
</template>
