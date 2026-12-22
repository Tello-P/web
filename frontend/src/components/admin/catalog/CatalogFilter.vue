<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { listCatalog } from '../../../api/admin'
import { useLatest } from '../../../composables/useLatest'
import SelectField from '../../ui/SelectField.vue'
import FieldError from '../../ui/FieldError.vue'

/** Universidad → grado → asignatura, hasta donde haga falta. */
const { depth } = defineProps<{ depth: 1 | 2 | 3 }>()
const university = defineModel<string>('university', { required: true })
const degree = defineModel<string>('degree', { default: '' })
const subject = defineModel<string>('subject', { default: '' })

const universities = useLatest(() => listCatalog('universities'), 'No se han podido cargar las universidades.')
const degrees = useLatest((id: string) => listCatalog('degrees', { university: id }), 'No se han podido cargar los grados.')
const subjects = useLatest((id: string) => listCatalog('subjects', { degree: id }), 'No se han podido cargar las asignaturas.')

onMounted(() => {
  void universities.load(undefined)
  if (depth > 1 && university.value) void degrees.load(university.value)
  if (depth > 2 && degree.value) void subjects.load(degree.value)
})
watch(university, (id) => {
  degree.value = ''
  if (depth < 2) return
  if (id) void degrees.load(id)
  else degrees.clear()
})
watch(degree, (id) => {
  subject.value = ''
  if (depth < 3) return
  if (id) void subjects.load(id)
  else subjects.clear()
})

const options = (items: { id: string; name: string }[], loading: boolean) =>
  [{ value: '', text: loading ? 'Cargando…' : 'Elige…' }, ...items.map((i) => ({ value: i.id, text: i.name }))]
const { items: us, loading: ul, error: ue } = universities
const { items: ds, loading: dl, error: de } = degrees
const { items: ss, loading: sl, error: se } = subjects
</script>

<template>
  <div class="grid gap-4 md:grid-cols-3">
    <SelectField v-model="university" label="Universidad" :options="options(us, ul)" />
    <SelectField v-if="depth > 1 && university" v-model="degree" label="Grado" :options="options(ds, dl)" />
    <SelectField v-if="depth > 2 && degree" v-model="subject" label="Asignatura" :options="options(ss, sl)" />
    <div v-if="ue || de || se" role="alert" class="md:col-span-3"><FieldError :text="ue || de || se" /></div>
  </div>
</template>
