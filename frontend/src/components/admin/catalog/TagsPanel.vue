<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { createCatalogItem, listCatalog, updateCatalogItem } from '../../../api/admin'
import { useLoad } from '../../../composables/useLoad'
import type { ReviewTag } from '../../../types/api'
import { nameError } from '../../../utils/admin'
import TextField from '../../ui/TextField.vue'
import AdminAction from '../AdminAction.vue'
import EditToggle from '../EditToggle.vue'
import InlineForm from '../InlineForm.vue'
import LoadState from '../LoadState.vue'
import CatalogRow from './CatalogRow.vue'
import DeleteAction from './DeleteAction.vue'

const { data, loading, error, reload } = useLoad(() => listCatalog('review_tags'), 'No se han podido cargar las etiquetas.')
onMounted(reload)

const TAKEN = 'Ya existe una etiqueta con ese nombre.'
const added = ref('')
const edited = ref('')
const errors = ref({ added: '', edited: '' })
function check(which: 'added' | 'edited') {
  errors.value[which] = nameError((which === 'added' ? added : edited).value)
  return !errors.value[which]
}
async function add() {
  const { name } = await createCatalogItem('review_tags', { name: added.value.trim() })
  added.value = ''
  await reload()
  return `Etiqueta añadida: ${name}.`
}
// PUT completo: sin `active`, una etiqueta retirada volvería a ofrecerse.
async function save(t: ReviewTag) {
  await updateCatalogItem('review_tags', t.id, { name: edited.value.trim(), active: t.active })
  await reload()
  return `Guardado: ${edited.value.trim()}.`
}
async function toggle(t: ReviewTag) {
  await updateCatalogItem('review_tags', t.id, { name: t.name, active: !t.active })
  await reload()
  return t.active ? `«${t.name}» deja de ofrecerse. Sigue en las reseñas que ya la llevan.` : `«${t.name}» vuelve a ofrecerse.`
}
</script>

<template>
  <p class="mt-5 max-w-reading text-ink-soft">Describen la docencia, no a la persona. Cambiar el nombre lo cambia en todas las reseñas que ya la llevan.</p>
  <InlineForm label="Añadir etiqueta" class="mt-4 max-w-reading" :check="() => check('added')" :run="add" :conflict="TAKEN">
    <div class="min-w-0 flex-1"><TextField v-model="added" label="Etiqueta nueva" maxlength="100" autocomplete="off" :error="errors.added" /></div>
  </InlineForm>
  <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
    <p v-if="!data!.length" class="mt-5 text-ink-soft">No hay ninguna etiqueta.</p>
    <ul class="mt-5">
      <CatalogRow v-for="t in data!" :key="t.id" :name="t.name" :status="t.active ? undefined : 'Retirada'">
        <AdminAction :label="t.active ? 'Retirar' : 'Volver a ofrecer'" variant="quiet" :about="t.name" :run="() => toggle(t)" />
        <EditToggle :about="t.name" :start="() => { edited = t.name; errors.edited = '' }" :check="() => check('edited')" :run="() => save(t)" :conflict="TAKEN">
          <div class="min-w-0 flex-1"><TextField v-model="edited" label="Nombre de la etiqueta" maxlength="100" :error="errors.edited" /></div>
        </EditToggle>
        <DeleteAction :id="t.id" kind="review_tags" :name="t.name" conflict="Hay reseñas que la llevan: retírala en vez de borrarla." :reload="reload" />
      </CatalogRow>
    </ul>
  </LoadState>
</template>
