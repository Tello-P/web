<script setup lang="ts">
import { computed, watch } from 'vue'
import { getCatalogItem, getReplies, listCatalog, listReviewsOf } from '../../api/admin'
import AdminPage from '../../components/admin/AdminPage.vue'
import AdminReviewList from '../../components/admin/AdminReviewList.vue'
import EditItem from '../../components/admin/EditItem.vue'
import LoadState from '../../components/admin/LoadState.vue'
import ModerationActions from '../../components/admin/ModerationActions.vue'
import ReplyEditor from '../../components/admin/ReplyEditor.vue'
import { useLoad } from '../../composables/useLoad'
import { setPageTitle } from '../../composables/usePage'
import { statusLabel } from '../../utils/admin'
import { plural } from '../../utils/ratings'

const { id } = defineProps<{ id: string }>()

async function loadSheet() {
  const [professor, links, replies] = await Promise.all([
    getCatalogItem('professors', id), listCatalog('professor_subjects', { professor: id }), getReplies(id),
  ])
  const subjects = await Promise.all(links.map((l) => getCatalogItem('subjects', l.subject)))
  const degrees = new Map(await Promise.all([...new Set(subjects.map((s) => s.degree))].map(async (iri) => [iri, await getCatalogItem('degrees', iri)] as const)))
  return {
    professor,
    // Sin clave: la API no la enseña (el vínculo, o algo de lo que cuelga, no es público).
    links: links.map((l, i) => ({ ...l, name: subjects[i].name, year: subjects[i].year, degree: degrees.get(subjects[i].degree)!.name, reply: replies?.[l['@id']] })),
  }
}
const { data: sheet, loading, error, reload } = useLoad(loadSheet, 'No se ha podido cargar la ficha.')
const { data: reviews, loading: loadingReviews, error: reviewsError, reload: reloadReviews } = useLoad(() => listReviewsOf(id), 'No se han podido cargar las reseñas.')
watch(() => id, () => { void reload(); void reloadReviews() }, { immediate: true })
watch(sheet, (s) => { if (s) setPageTitle(s.professor.fullName) })

const reloadAll = async () => { await Promise.all([reload(), reloadReviews()]) }
const counts = computed(() => {
  const all = reviews.value ?? []
  const hidden = all.filter((r) => r.status === 'hidden').length
  return `${plural(all.length, 'reseña', 'reseñas')}${hidden ? `, ${plural(hidden, 'oculta', 'ocultas')}` : ''}`
})
</script>

<template>
  <AdminPage :title="sheet?.professor.fullName ?? 'Docente'">
    <LoadState :loading="loading" :error="error" :ready="!!sheet" @retry="reloadAll">
      <template v-if="sheet">
        <p>
          <strong class="font-bold">{{ statusLabel(sheet.professor.status) }}</strong>
          <span v-if="reviews" class="text-ink-soft">, {{ counts }}</span>
          <template v-if="sheet.professor.reported">. Tiene una denuncia pendiente: <RouterLink class="link" :to="{ name: 'admin-moderation' }">ver la cola</RouterLink></template>
        </p>
        <div data-row tabindex="-1" class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2">
          <ModerationActions :id="id" type="professor" :name="sheet.professor.fullName" :status="sheet.professor.status" :reported="sheet.professor.reported || sheet.professor.needsReview" :reload="reloadAll" />
          <EditItem :id="id" type="professor" :about="sheet.professor.fullName" :reload="reload" />
          <a v-if="sheet.professor.status === 'published'" class="link inline-flex min-h-11 items-center" :href="`/professors/${id}`">Ver la ficha pública</a>
        </div>

        <section aria-labelledby="respuestas" class="mt-10">
          <h2 id="respuestas" class="text-heading font-bold">Asignaturas y respuestas</h2>
          <p v-if="!sheet.links.length" class="text-ink-soft">No tiene ninguna asignatura. Se añaden desde <RouterLink class="link" :to="{ name: 'admin-catalog', query: { seccion: 'vinculos' } }">el catálogo</RouterLink>.</p>
          <ul class="mt-4">
            <li v-for="l in sheet.links" :key="l.id" data-row tabindex="-1" class="grid gap-x-8 border-t border-line py-4 md:grid-cols-[1fr_auto]">
              <div class="min-w-0">
                <h3 class="text-lead font-bold break-words">{{ l.name }}</h3>
                <p class="break-words text-ink-soft"><strong v-if="l.status !== 'published'" class="font-bold text-ink">{{ statusLabel(l.status, 'professor_subject') }}. </strong>{{ l.degree }}, curso {{ l.year }}</p>
              </div>
              <div class="flex flex-wrap items-center gap-x-5 gap-y-2 md:row-start-1 md:col-start-2">
                <ModerationActions :id="l.id" type="professor_subject" :name="`${sheet.professor.fullName} en ${l.name}`" :status="l.status" :reload="reload" />
              </div>
              <ReplyEditor v-if="l.reply !== undefined" class="min-w-0 md:col-span-2" :link-id="l.id" :subject="l.name" :professor="sheet.professor.fullName" :reply="l.reply" :reload="reload" />
              <p v-else class="text-note text-ink-soft md:col-span-2">Mientras no sea pública, aquí no se puede ver ni cambiar su respuesta.</p>
            </li>
          </ul>
        </section>

        <section aria-labelledby="resenas" class="mt-10">
          <h2 id="resenas" class="text-heading font-bold">Reseñas</h2>
          <LoadState :loading="loadingReviews" :error="reviewsError" :ready="!!reviews" @retry="reloadReviews">
            <p v-if="!reviews!.length" class="text-ink-soft">Todavía no tiene ninguna.</p>
            <AdminReviewList v-else :reviews="reviews!" :reload="reloadReviews" />
          </LoadState>
        </section>
      </template>
    </LoadState>
  </AdminPage>
</template>
