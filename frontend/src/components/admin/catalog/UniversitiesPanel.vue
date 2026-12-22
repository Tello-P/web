<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { createCatalogItem, listCatalog, updateCatalogItem } from '../../../api/admin'
import { useLoad } from '../../../composables/useLoad'
import type { University, UniversityDomain } from '../../../types/api'
import { nameError } from '../../../utils/admin'
import { plural } from '../../../utils/ratings'
import TextField from '../../ui/TextField.vue'
import EditToggle from '../EditToggle.vue'
import InlineForm from '../InlineForm.vue'
import LoadState from '../LoadState.vue'
import CatalogRow from './CatalogRow.vue'
import DeleteAction from './DeleteAction.vue'
import DomainManager from './DomainManager.vue'

const { data, loading, error, reload } = useLoad(async () => {
  const [universities, domains] = await Promise.all([listCatalog('universities'), listCatalog('university_domains')])
  return universities.map((u) => ({ ...u, domains: domains.filter((d) => d.university === u['@id']) }))
}, 'No se han podido cargar las universidades.')
onMounted(reload)

const open = ref('')
const added = reactive({ name: '', acronym: '' })
const edited = reactive({ name: '', acronym: '' })
const errors = reactive({ added: { name: '', acronym: '' }, edited: { name: '', acronym: '' } })

function check(which: 'added' | 'edited') {
  const form = which === 'added' ? added : edited
  errors[which] = { name: nameError(form.name), acronym: form.acronym.trim() ? '' : 'Escribe las siglas.' }
  return !errors[which].name && !errors[which].acronym
}
const bodyOf = (form: typeof added) => ({ name: form.name.trim(), acronym: form.acronym.trim() })

async function add() {
  const created = await createCatalogItem('universities', bodyOf(added))
  Object.assign(added, { name: '', acronym: '' })
  await reload()
  open.value = created.id
  return `Añadida: ${created.name}. Ponle un dominio de correo para que sus estudiantes puedan registrarse.`
}
async function save(id: string) {
  await updateCatalogItem('universities', id, bodyOf(edited))
  await reload()
  return `Guardado: ${edited.name.trim()}.`
}
function start(u: University) {
  Object.assign(edited, { name: u.name, acronym: u.acronym })
  errors.edited = { name: '', acronym: '' }
}
const describe = (domains: UniversityDomain[]) => (domains.length ? domains.map((d) => d.domain).join(', ') : 'Sin dominios de correo')
</script>

<template>
  <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
    <details class="mt-5 max-w-reading">
      <summary class="link min-h-11 content-center font-semibold">Añadir una universidad</summary>
      <InlineForm label="Añadir universidad" class="mt-2 mb-4" :check="() => check('added')" :run="add">
        <div class="min-w-0 flex-[1_1_16rem]"><TextField v-model="added.name" label="Nombre" maxlength="255" :error="errors.added.name" /></div>
        <div class="w-36"><TextField v-model="added.acronym" label="Siglas" maxlength="20" :error="errors.added.acronym" /></div>
      </InlineForm>
    </details>
    <p class="mt-3 text-note text-ink-soft">{{ plural(data!.length, 'universidad', 'universidades') }}</p>
    <ul class="mt-2">
      <CatalogRow v-for="u in data!" :key="u.id" :name="`${u.name} (${u.acronym})`" :detail="describe(u.domains)">
        <button type="button" class="link min-h-11" :aria-label="`Dominios de ${u.name}`" :aria-expanded="open === u.id" @click="open = open === u.id ? '' : u.id">Dominios</button>
        <EditToggle :about="u.name" :start="() => start(u)" :check="() => check('edited')" :run="() => save(u.id)">
          <div class="min-w-0 flex-[1_1_16rem]"><TextField v-model="edited.name" label="Nombre" maxlength="255" :error="errors.edited.name" /></div>
          <div class="w-36"><TextField v-model="edited.acronym" label="Siglas" maxlength="20" :error="errors.edited.acronym" /></div>
        </EditToggle>
        <DeleteAction kind="universities" :id="u.id" :name="u.name" text="Se borran también sus dominios de correo. No se puede deshacer." conflict="Tiene grados o cuentas: no se puede borrar." :reload="reload" />
        <template #below><DomainManager v-if="open === u.id" :university="u" :domains="u.domains" :reload="reload" /></template>
      </CatalogRow>
    </ul>
  </LoadState>
</template>
