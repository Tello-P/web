<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import type { ProfessorSummary } from '../../types/ratings'
import { plural } from '../../utils/ratings'
import CalculationDialog from '../ratings/CalculationDialog.vue'
import DotStrip from '../ratings/DotStrip.vue'
import FewReviewsNotice from '../ratings/FewReviewsNotice.vue'
import ReportedNotice from '../ratings/ReportedNotice.vue'
import ScoreFigure from '../ratings/ScoreFigure.vue'
import BaseButton from '../ui/BaseButton.vue'
import EmptyState from '../ui/EmptyState.vue'
import SubjectReport from './SubjectReport.vue'

/**
 * Ficha de docente. Manda la asignatura: el conjunto va el último y sin
 * protagonismo. El slot recibe la pareja de la que hay que listar reseñas, o
 * null para todas las publicadas.
 */
const { summary } = defineProps<{
  professor: { id: string; fullName: string }
  summary: ProfessorSummary
  /** Dónde se reseña cada pareja docente-asignatura. */
  reviewTo: (professorSubject: string) => string
}>()
defineEmits<{ report: [] }>()
defineSlots<{ reviews(props: { professorSubject: string | null }): unknown }>()
const tab = defineModel<string>('tab')

const OVERALL = 'conjunto'
const subjects = computed(() => [...summary.subjects].sort((a, b) => b.reviewCount - a.reviewCount))
const several = computed(() => subjects.value.filter((s) => s.published).length > 1)
const universities = computed(() => [...new Set(subjects.value.map((s) => s.university.name))].join(' y '))
const current = computed({
  get: () => tab.value ?? subjects.value[0]?.professorSubject,
  set: (value) => { tab.value = value },
})
// Con «En conjunto» abierto, la primera asignatura.
const target = computed(() => subjects.value.find((s) => s.professorSubject === current.value) ?? subjects.value[0])
// Las reseñas de una pestaña se piden al abrirla por primera vez.
const seen = reactive(new Set<string>())
watch(current, (value) => { if (value) seen.add(value) }, { immediate: true })
const trigger = 'group flex w-full cursor-pointer flex-col rounded-panel px-4 py-3.5 text-left transition-colors duration-150 hover:bg-petrol-wash data-[state=active]:bg-petrol data-[state=active]:text-paper data-[state=active]:[--dot-color:var(--color-paper)]'
const small = 'text-note text-ink-soft group-data-[state=active]:text-paper'
const panel = 'data-[state=inactive]:hidden print:data-[state=inactive]:mt-12 print:data-[state=inactive]:block'
</script>

<template>
  <article class="page pt-8 pb-20 sm:pt-12">
    <header class="flex flex-wrap items-end justify-between gap-x-10 gap-y-6">
      <div class="min-w-0">
        <h1 class="text-name font-extrabold tracking-[-0.025em] break-words">{{ professor.fullName }}</h1>
        <p v-if="universities" class="mt-3 text-lead text-ink-soft">{{ universities }}</p>
      </div>
      <BaseButton v-if="target" class="print:hidden" :to="reviewTo(target.professorSubject)">Escribir una reseña</BaseButton>
    </header>
    <ReportedNotice v-if="summary.reported" level="page" class="mt-6" />

    <TabsRoot v-if="subjects.length" v-model="current" orientation="vertical" activation-mode="automatic" class="mt-10 grid items-start gap-x-14 gap-y-10 lg:mt-14 lg:grid-cols-[19rem_minmax(0,1fr)]">
      <TabsList class="grid gap-1 sm:max-lg:grid-cols-2 lg:sticky lg:top-2 lg:-mt-1 lg:-ml-5 lg:max-h-[calc(100dvh-1rem)] lg:overflow-y-auto lg:p-1 print:hidden" aria-label="Asignaturas">
        <TabsTrigger v-for="s in subjects" :key="s.professorSubject" :value="s.professorSubject" :class="trigger">
          <span class="block text-lead font-bold">{{ s.subject.name }}</span>
          <span :class="['block', small]">{{ s.degree.name }}</span>
          <span class="mt-2.5 block [--dot:8px]"><DotStrip :filled="s.reviewCount" /></span>
          <span :class="['mt-1.5 block tabular-nums', small]">
            {{ s.reviewCount ? plural(s.reviewCount, 'reseña', 'reseñas') : 'Sin reseñas' }}
          </span>
        </TabsTrigger>
        <TabsTrigger v-if="summary.overall && several" :value="OVERALL" :class="trigger">
          <span class="block text-lead font-bold">En conjunto</span>
          <span :class="['block', small]">Suma de todas las asignaturas</span>
        </TabsTrigger>
      </TabsList>

      <div class="min-w-0">
        <TabsContent v-for="s in subjects" :key="s.professorSubject" :value="s.professorSubject" force-mount :class="panel">
          <SubjectReport :data="s" :professor="professor.fullName" :min="summary.minReviews">
            <slot v-if="seen.has(s.professorSubject)" name="reviews" :professor-subject="s.professorSubject" />
          </SubjectReport>
        </TabsContent>
        <TabsContent v-if="summary.overall && several" :value="OVERALL" force-mount :class="panel">
          <h2 class="text-title font-bold tracking-tight">En conjunto</h2>
          <p class="mt-1.5 max-w-reading text-body text-ink-soft">Mezcla asignaturas distintas: para elegir, mira antes la que te toca.</p>
          <FewReviewsNotice class="mt-6" :count="summary.overall.reviewCount" :min="summary.minReviews" />
          <ScoreFigure class="mt-8" wide combined measure="global" :score="summary.overall.scores.global" :count="summary.overall.reviewCount" />
          <div class="mt-10 grid gap-x-12 gap-y-10 md:grid-cols-2">
            <ScoreFigure combined measure="difficulty" :score="summary.overall.scores.difficulty" :count="summary.overall.reviewCount" />
            <ScoreFigure combined measure="workload" :score="summary.overall.scores.workload" :count="summary.overall.reviewCount" />
          </div>
          <div class="mt-8"><CalculationDialog :min="summary.minReviews" /></div>
          <div class="mt-12 print:hidden"><slot v-if="seen.has(OVERALL)" name="reviews" :professor-subject="null" /></div>
        </TabsContent>
      </div>
    </TabsRoot>

    <EmptyState v-else class="mt-14" title="Aún no tiene asignaturas">
      <p>Cuando se añada la primera, podrás reseñarla desde aquí.</p>
    </EmptyState>

    <footer class="mt-20 flex flex-wrap items-center gap-x-10 gap-y-2 rounded-panel bg-petrol-wash px-5 py-4 sm:px-7 print:hidden">
      <p>¿Ves un error? <button type="button" class="link min-h-11 font-semibold" @click="$emit('report')">Avísanos</button></p>
      <p>¿Eres {{ professor.fullName }}? <RouterLink class="link inline-flex min-h-11 items-center font-semibold" :to="{ path: '/para-docentes', query: { docente: professor.id } }">Responde o corrige tu ficha</RouterLink></p>
    </footer>
  </article>
</template>
