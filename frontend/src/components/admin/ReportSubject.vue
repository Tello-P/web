<script setup lang="ts">
import { onMounted } from 'vue'
import { getCatalogItem } from '../../api/admin'
import { http } from '../../api/http'
import { useLoad } from '../../composables/useLoad'
import type { Report } from '../../types/api'
import type { PublicReview } from '../../types/ratings'

/** De qué va una denuncia. La API solo da la IRI, y una reseña retirada ya no se puede leer por ella. */
const { report } = defineProps<{ report: Report }>()

interface Subject { kind: string; name: string; professor?: string }

async function describe(): Promise<Subject> {
  if (report.professor) {
    const { id, fullName } = await getCatalogItem('professors', report.professor)
    return { kind: 'Docente', name: fullName, professor: id }
  }
  if (report.degree) return { kind: 'Grado', name: (await getCatalogItem('degrees', report.degree)).name }
  if (report.subject) return { kind: 'Asignatura', name: (await getCatalogItem('subjects', report.subject)).name }
  const { data } = await http.get<PublicReview>(report.review!)
  const link = await getCatalogItem('professor_subjects', data.professorSubject)
  const { id, fullName } = await getCatalogItem('professors', link.professor)
  return { kind: 'Reseña', name: `Sobre ${fullName}, en ${data.subject.name}`, professor: id }
}
const { data, loading, reload } = useLoad(describe, '')
onMounted(reload)
</script>

<template>
  <p class="font-bold break-words">
    <template v-if="data">
      {{ data.kind }}:
      <RouterLink v-if="data.professor" class="link" :to="{ name: 'admin-professor', params: { id: data.professor } }">{{ data.name }}</RouterLink>
      <template v-else>{{ data.name }}</template>
    </template>
    <span v-else-if="loading" class="font-normal text-ink-soft">Cargando…</span>
    <template v-else>{{ report.review ? 'Una reseña que ya no es pública' : 'Algo que ya no existe' }}</template>
  </p>
</template>
