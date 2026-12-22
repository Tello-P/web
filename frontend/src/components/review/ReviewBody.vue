<script setup lang="ts">
import { computed } from 'vue'
import type { Answers, Attendance } from '../../types/ratings'
import { ATTENDANCE, formatList, QUESTION_GROUPS, QUESTIONS } from '../../utils/ratings'
import ScoreTrack from '../ratings/ScoreTrack.vue'

/** Lo que dice una reseña: tres notas, solo lo contestado y etiquetas. */
const { review } = defineProps<{
  review: Answers & {
    scoreGlobal: number
    scoreDifficulty: number
    scoreWorkload: number
    attendance?: Attendance | null
    tags: { id: string; name: string }[]
  }
}>()

const keys = QUESTION_GROUPS.flatMap((g) => g.keys)
const said = (value: boolean) => keys.filter((k) => review[k] === value).map((k) => QUESTIONS[k].short)
const yes = computed(() => said(true))
const no = computed(() => said(false))
</script>

<template>
  <div>
    <div class="grid grid-cols-3 gap-x-5 @2xl:gap-x-8">
      <ScoreTrack measure="global" :score="review.scoreGlobal" short="Valoración" />
      <ScoreTrack measure="difficulty" :score="review.scoreDifficulty" />
      <ScoreTrack measure="workload" :score="review.scoreWorkload" short="Carga" />
    </div>
    <dl v-if="yes.length || no.length || review.attendance" class="mt-4 grid grid-cols-[1.5rem_1fr] gap-x-3 gap-y-1 text-body">
      <template v-if="yes.length"><dt class="font-semibold">Sí</dt><dd>{{ formatList(yes) }}</dd></template>
      <template v-if="no.length"><dt class="font-semibold">No</dt><dd>{{ formatList(no) }}</dd></template>
      <div v-if="review.attendance" class="col-span-2 flex gap-x-3"><dt class="font-semibold">Asistencia</dt><dd>{{ ATTENDANCE[review.attendance].toLowerCase() }}</dd></div>
    </dl>
    <ul v-if="review.tags.length" class="mt-3 flex flex-wrap gap-1.5" aria-label="Etiquetas">
      <li v-for="t in review.tags" :key="t.id" class="rounded-full bg-petrol-wash px-3 py-1 text-note">{{ t.name }}</li>
    </ul>
  </div>
</template>
