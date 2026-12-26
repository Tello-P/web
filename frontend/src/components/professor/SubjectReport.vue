<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import IconCaret from '~icons/ph/caret-down-bold'
import type { Attendance, SubjectSummary } from '../../types/ratings'
import { ATTENDANCE, QUESTION_GROUPS } from '../../utils/ratings'
import AnswerSummary from '../ratings/AnswerSummary.vue'
import CalculationDialog from '../ratings/CalculationDialog.vue'
import DotStrip from '../ratings/DotStrip.vue'
import FewReviewsNotice from '../ratings/FewReviewsNotice.vue'
import ReplyNote from '../ratings/ReplyNote.vue'
import ReportedNotice from '../ratings/ReportedNotice.vue'
import ScoreFigure from '../ratings/ScoreFigure.vue'
import EmptyState from '../ui/EmptyState.vue'

/** Todo lo que se sabe de un docente en una asignatura. */
const { data } = defineProps<{ data: SubjectSummary; professor: string; min: number }>()

const id = useId()
// La API las da todas, de más a menos repetida.
const TOP_TAGS = 6
// En móvil la ficha es muy larga: «En clase» se ve y el resto se abre al tocarlo.
const open = ref<Record<string, boolean>>({ 'En clase': true })
const YEARS = ['primer', 'segundo', 'tercer', 'cuarto', 'quinto', 'sexto']
const place = computed(() => {
  const year = data.subject.year ? YEARS[data.subject.year - 1] : undefined
  return year ? `${data.degree.name}, ${year} curso` : data.degree.name
})
const groups = computed(() => data.published
  ? QUESTION_GROUPS.map((g) => ({
      title: g.title,
      answers: g.keys.flatMap((k) => data.questions.filter((q) => q.key === k)),
    })).filter((g) => g.answers.length)
  : [])
const attendance = computed(() => {
  if (!data.published) return null
  const total = Object.values(data.attendance).reduce((a, b) => a + b, 0)
  if (!total) return null
  return { total, rows: (Object.keys(ATTENDANCE) as Attendance[]).map((k) => ({ text: ATTENDANCE[k], count: data.published ? data.attendance[k] : 0 })) }
})
</script>

<template>
  <div>
    <header>
      <h2 class="text-title font-bold tracking-tight">{{ data.subject.name }}</h2>
      <p class="mt-1.5 text-body text-ink-soft">{{ place }}</p>
      <ReportedNotice v-if="data.reported" level="subject" class="mt-4" />
    </header>

    <template v-if="data.published">
      <FewReviewsNotice class="mt-6" :count="data.reviewCount" :min="min" />
      <ScoreFigure class="mt-8" wide measure="global" :score="data.scores.global" :count="data.reviewCount" :years="data.academicYears" />
      <div class="mt-10 grid gap-x-12 gap-y-10 md:grid-cols-2">
        <ScoreFigure measure="difficulty" :score="data.scores.difficulty" :count="data.reviewCount" :years="data.academicYears" />
        <ScoreFigure measure="workload" :score="data.scores.workload" :count="data.reviewCount" :years="data.academicYears" />
      </div>
      <div class="mt-8 flex flex-wrap gap-x-7 print:hidden">
        <a :href="`#${id}-reviews`" class="link inline-flex min-h-11 items-center font-semibold">{{ data.reviewCount === 1 ? 'Leer la reseña' : `Leer las ${data.reviewCount} reseñas` }}</a>
        <CalculationDialog :min="min" />
      </div>

      <ReplyNote v-if="data.reply" class="mt-8" :reply="data.reply" :professor="professor" />

      <section v-for="(g, i) in groups" :key="g.title" class="mt-6 sm:mt-12">
        <h3 class="text-heading font-bold">
          <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 text-left sm:hidden" :aria-expanded="!!open[g.title]" :aria-controls="`${id}-group${i}`" @click="open[g.title] = !open[g.title]">
            {{ g.title }}<IconCaret :class="['transition-transform duration-150', { 'rotate-180': open[g.title] }]" aria-hidden="true" />
          </button>
          <span class="max-sm:hidden">{{ g.title }}</span>
        </h3>
        <ul :id="`${id}-group${i}`" :class="['mt-3 space-y-4 sm:mt-5 print:block', { 'max-sm:hidden': !open[g.title] }]"><AnswerSummary v-for="a in g.answers" :key="a.key" :answer="a" /></ul>
      </section>

      <section v-if="attendance" class="mt-6 sm:mt-12" data-keep>
        <h3 class="text-heading font-bold">
          <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 text-left sm:hidden" :aria-expanded="!!open.attendance" :aria-controls="`${id}-attendance`" @click="open.attendance = !open.attendance">
            Ir a clase<IconCaret :class="['transition-transform duration-150', { 'rotate-180': open.attendance }]" aria-hidden="true" />
          </button>
          <span class="max-sm:hidden">Ir a clase</span>
        </h3>
        <ul :id="`${id}-attendance`" :class="['mt-3 space-y-4 sm:mt-5 print:block', { 'max-sm:hidden': !open.attendance }]">
          <li v-for="r in attendance.rows" :key="r.text" class="grid items-center gap-x-8 gap-y-2 sm:grid-cols-[1fr_minmax(0,16.25rem)]">
            <p><strong class="font-bold tabular-nums">{{ r.count }}&nbsp;de&nbsp;{{ attendance.total }}</strong>: {{ r.text.toLowerCase() }}</p>
            <DotStrip class="[--dot:10px]" :filled="r.count" />
          </li>
        </ul>
      </section>

      <section v-if="data.tags.length" class="mt-12" data-keep>
        <h3 class="text-heading font-bold">Lo que más se repite</h3>
        <ul class="mt-4 flex flex-wrap gap-2">
          <li v-for="t in data.tags.slice(0, TOP_TAGS)" :key="t.id" class="rounded-full bg-petrol-wash px-4 py-2">{{ t.name }} <strong class="font-bold tabular-nums">{{ t.count }}</strong></li>
        </ul>
      </section>

      <div :id="`${id}-reviews`" tabindex="-1" class="mt-16 scroll-mt-6 outline-none"><slot /></div>
    </template>

    <template v-else>
      <EmptyState class="mt-9" title="Aún no hay reseñas"><p>Si la has cursado con {{ professor }}, puedes escribir la primera.</p></EmptyState>
      <ReplyNote v-if="data.reply" class="mt-10" :reply="data.reply" :professor="professor" />
    </template>
  </div>
</template>
