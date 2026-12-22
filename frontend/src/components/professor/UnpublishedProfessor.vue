<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getByIri, listProfessorSubjects } from '../../api/professors'
import type { Professor, Subject } from '../../types/api'
import { idOf } from '../../utils/iri'
import BaseButton from '../ui/BaseButton.vue'
import LoadError from '../ui/LoadError.vue'
import NoticeBox from '../ui/NoticeBox.vue'

/** Ficha que solo ven quien la propuso y la administración. */
const { professor } = defineProps<{ professor: Professor }>()
const links = ref<{ id: string; name: string }[]>([])
const failed = ref(false)

async function load() {
  failed.value = false
  try {
    const pairs = await listProfessorSubjects(professor.id)
    links.value = await Promise.all(pairs.map(async (p) => ({ id: idOf(p['@id']), name: (await getByIri<Subject>(p.subject)).name })))
  } catch {
    failed.value = true
  }
}
onMounted(load)
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <h1 class="text-name font-extrabold tracking-[-0.025em] break-words">{{ professor.fullName }}</h1>
    <NoticeBox class="mt-7 max-w-reading" :title="professor.status === 'pending' ? 'Pendiente de aprobar' : 'Esta ficha no es pública'">
      {{ professor.status === 'pending' ? 'De momento solo la ves tú. Te avisaremos por correo cuando la revisemos.' : 'Solo la ve la administración.' }}
    </NoticeBox>
    <LoadError v-if="failed" class="mt-10" text="No se han podido cargar sus asignaturas." @retry="load" />
    <section v-else-if="links.length" class="mt-12">
      <h2 class="text-heading font-bold">Asignaturas</h2>
      <p v-if="professor.status === 'pending'" class="mt-1 text-ink-soft">Puedes reseñarlas ya: tu reseña contará cuando se apruebe la ficha.</p>
      <ul class="mt-5 max-w-reading space-y-3">
        <li v-for="l in links" :key="l.id" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
          <span class="text-lead font-bold">{{ l.name }}</span>
          <BaseButton v-if="professor.status === 'pending'" variant="secondary" :to="`/resenar/${l.id}`">Reseñar</BaseButton>
        </li>
      </ul>
    </section>
  </div>
</template>
