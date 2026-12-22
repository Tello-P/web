<script setup lang="ts">
import { reactive, ref } from 'vue'
import { getCatalogItem, updateCatalogItem } from '../../api/admin'
import { nameError, yearError } from '../../utils/admin'
import TextField from '../ui/TextField.vue'
import EditToggle from './EditToggle.vue'

/** Corregir el nombre (y el curso) de algo del catálogo sin salir de la página. */
const { type, id, reload } = defineProps<{
  type: 'degree' | 'subject' | 'professor'
  id: string
  about: string
  reload: () => Promise<void>
}>()
const form = reactive({ name: '', year: '' })
const errors = ref({ name: '', year: '' })

async function start() {
  errors.value = { name: '', year: '' }
  if (type === 'professor') form.name = (await getCatalogItem('professors', id)).fullName
  else if (type === 'degree') form.name = (await getCatalogItem('degrees', id)).name
  else {
    const subject = await getCatalogItem('subjects', id)
    Object.assign(form, { name: subject.name, year: String(subject.year) })
  }
}
function check() {
  errors.value = { name: nameError(form.name), year: type === 'subject' ? yearError(form.year) : '' }
  return !errors.value.name && !errors.value.year
}
async function run() {
  const name = form.name.trim()
  if (type === 'professor') await updateCatalogItem('professors', id, { fullName: name })
  else if (type === 'degree') await updateCatalogItem('degrees', id, { name })
  else await updateCatalogItem('subjects', id, { name, year: Number(form.year) })
  await reload()
  return `Guardado: ${name}.`
}
</script>

<template>
  <EditToggle label="Corregir datos" :about="about" :start="start" :check="check" :run="run">
    <div class="min-w-0 flex-[1_1_14rem]"><TextField v-model="form.name" :label="type === 'professor' ? 'Nombre y apellidos' : 'Nombre'" maxlength="255" :error="errors.name" /></div>
    <div v-if="type === 'subject'" class="w-40"><TextField v-model="form.year" label="Curso" type="number" min="1" max="6" :error="errors.year" /></div>
  </EditToggle>
</template>
