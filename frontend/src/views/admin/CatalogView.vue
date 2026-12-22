<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import AdminPage from '../../components/admin/AdminPage.vue'
import DegreesPanel from '../../components/admin/catalog/DegreesPanel.vue'
import LinksPanel from '../../components/admin/catalog/LinksPanel.vue'
import ProfessorsPanel from '../../components/admin/catalog/ProfessorsPanel.vue'
import SubjectsPanel from '../../components/admin/catalog/SubjectsPanel.vue'
import TagsPanel from '../../components/admin/catalog/TagsPanel.vue'
import UniversitiesPanel from '../../components/admin/catalog/UniversitiesPanel.vue'

const SECTIONS = [
  { id: 'universidades', text: 'Universidades' }, { id: 'grados', text: 'Grados' }, { id: 'asignaturas', text: 'Asignaturas' },
  { id: 'docentes', text: 'Docentes' }, { id: 'vinculos', text: 'Vínculos' }, { id: 'etiquetas', text: 'Etiquetas' },
]
const route = useRoute()
const section = computed(() => SECTIONS.find((s) => s.id === route.query.seccion) ?? SECTIONS[0])

// Lo elegido se conserva al cambiar de sección.
const university = ref('')
const degree = ref('')
const subject = ref('')
</script>

<template>
  <AdminPage title="Catálogo">
    <nav aria-label="Secciones del catálogo" class="-mx-2 flex flex-wrap">
      <RouterLink v-for="s in SECTIONS" :key="s.id" v-slot="{ href, navigate }" custom :to="{ query: { seccion: s.id } }">
        <a
          :href="href" :aria-current="s.id === section.id ? 'true' : undefined"
          class="inline-flex min-h-11 items-center px-2 underline-offset-[0.35em] hover:underline aria-[current=true]:font-bold aria-[current=true]:underline aria-[current=true]:decoration-2" @click="navigate"
        >{{ s.text }}</a>
      </RouterLink>
    </nav>
    <section :aria-label="section.text">
      <UniversitiesPanel v-if="section.id === 'universidades'" />
      <DegreesPanel v-else-if="section.id === 'grados'" v-model:university="university" />
      <SubjectsPanel v-else-if="section.id === 'asignaturas'" v-model:university="university" v-model:degree="degree" />
      <ProfessorsPanel v-else-if="section.id === 'docentes'" v-model:university="university" />
      <LinksPanel v-else-if="section.id === 'vinculos'" v-model:university="university" v-model:degree="degree" v-model:subject="subject" />
      <TagsPanel v-else />
    </section>
  </AdminPage>
</template>
