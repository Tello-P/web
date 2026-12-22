<script setup lang="ts">
import { computed } from 'vue'
import IconThumb from '~icons/ph/thumbs-up'
import IconThumbFill from '~icons/ph/thumbs-up-fill'
import type { PublicReview } from '../../types/ratings'
import { academicYear, ATTENDANCE, formatList, QUESTION_GROUPS, QUESTIONS } from '../../utils/ratings'
import ReportedNotice from '../ratings/ReportedNotice.vue'
import ScoreTrack from '../ratings/ScoreTrack.vue'

/** Una reseña. Sin autor ni fecha: solo el curso. Lo no contestado no sale. */
const { review } = defineProps<{
  review: PublicReview
  showSubject?: boolean
  /** «Así se verá»: sin acciones. */
  preview?: boolean
}>()
defineEmits<{ useful: []; report: []; edit: [] }>()

const keys = QUESTION_GROUPS.flatMap((g) => g.keys)
const said = (value: boolean) => keys.filter((k) => review[k] === value).map((k) => QUESTIONS[k].short)
const yes = computed(() => said(true))
const no = computed(() => said(false))
</script>

<template>
  <li class="grid gap-x-8 gap-y-4 border-t border-line py-6 @2xl:grid-cols-[8.5rem_1fr]" data-keep>
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 @2xl:block">
      <component :is="preview ? 'p' : 'h4'" class="text-body font-bold">Curso {{ academicYear(review.academicYear) }}</component>
      <p v-if="review.mine" class="flex items-center gap-1.5 text-note font-semibold"><span class="dot dot-you" aria-hidden="true" />Tu reseña</p>
      <p v-else class="text-note text-ink-soft">Estudiante verificado</p>
      <p v-if="showSubject" class="mt-1 basis-full text-note font-semibold">{{ review.subject.name }}</p>
    </div>
    <div class="min-w-0">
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
      <ReportedNotice v-if="review.reported" level="review" class="mt-3" />
      <div v-if="!preview" class="mt-2 -mb-2 flex flex-wrap items-center gap-x-5 text-note print:hidden">
        <template v-if="review.mine">
          <span v-if="review.likeCount" class="text-ink-soft">Útil para {{ review.likeCount }}</span>
          <button type="button" class="link min-h-11" @click="$emit('edit')">Editar</button>
        </template>
        <template v-else>
          <button
            type="button" :aria-pressed="!!review.likedByMe"
            class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-petrol hover:underline"
            @click="$emit('useful')"
          >
            <component :is="review.likedByMe ? IconThumbFill : IconThumb" aria-hidden="true" />Útil<span v-if="review.likeCount" class="tabular-nums">{{ review.likeCount }}</span>
          </button>
          <button type="button" class="min-h-11 text-ink-soft hover:text-ink hover:underline" @click="$emit('report')">Denunciar</button>
        </template>
      </div>
    </div>
  </li>
</template>
