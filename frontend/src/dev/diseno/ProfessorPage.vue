<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppShell from '../../components/layout/AppShell.vue'
import ProfessorReport from '../../components/professor/ProfessorReport.vue'
import ReportDialog from '../../components/review/ReportDialog.vue'
import ReviewList, { type ReviewSort } from '../../components/review/ReviewList.vue'
import type { PublicReview } from '../../types/ratings'
import { MIN, professor, reportedSummary, reviews as all, summary } from './mock'

// ?denuncias enseña los avisos; ?asignatura=ps2 abre una pestaña concreta.
const route = useRoute()
const data = computed(() => ('denuncias' in route.query ? reportedSummary : summary))
const tab = ref(route.query.asignatura ? `/api/professor_subjects/${String(route.query.asignatura)}` : undefined)

const reviews = reactive(all.map((r) => ({ ...r })))
const sort = ref<ReviewSort>('useful')
const subject = ref('')
const shown = reactive<Record<string, number>>({})
const published = summary.subjects.filter((s) => s.published).map((s) => s.subject)

function page(pair: string | null) {
  const list = reviews
    .filter((r) => (pair ? r.professorSubject === pair : !subject.value || r.subject.id === subject.value))
    .sort((a, b) => (sort.value === 'useful' && b.likeCount - a.likeCount) || b.academicYear - a.academicYear)
  return { total: list.length, items: list.slice(0, shown[pair ?? ''] ?? MIN) }
}
const more = (pair: string | null) => { shown[pair ?? ''] = (shown[pair ?? ''] ?? MIN) + 10 }
function useful(r: PublicReview) {
  r.likedByMe = !r.likedByMe
  r.likeCount += r.likedByMe ? 1 : -1
}

const reporting = ref(false)
const about = ref('')
const status = ref<'idle' | 'done'>('idle')
function report(what: string) {
  about.value = what
  status.value = 'idle'
  reporting.value = true
}
</script>

<template>
  <AppShell>
    <ProfessorReport v-model:tab="tab" :professor="professor" :summary="data" review-to="/_diseno/resena" @report="report(`la ficha de ${professor.fullName}`)">
      <template #reviews="{ professorSubject }">
        <ReviewList
          v-model:sort="sort" v-model:subject="subject"
          :reviews="page(professorSubject).items" :total="page(professorSubject).total" :subjects="professorSubject ? [] : published"
          @more="more(professorSubject)" @useful="useful" @report="report('una reseña')"
        />
      </template>
    </ProfessorReport>
    <ReportDialog v-model:open="reporting" :about="about" :status="status" @submit="status = 'done'" />
  </AppShell>
</template>
