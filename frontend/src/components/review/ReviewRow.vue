<script setup lang="ts">
import IconThumb from '~icons/ph/thumbs-up'
import IconThumbFill from '~icons/ph/thumbs-up-fill'
import type { PublicReview } from '../../types/ratings'
import { academicYear } from '../../utils/ratings'
import ReportedNotice from '../ratings/ReportedNotice.vue'
import ReviewBody from './ReviewBody.vue'

/** Una reseña. Sin autor ni fecha: solo el curso. Lo no contestado no sale. */
defineProps<{
  review: PublicReview
  showSubject?: boolean
  /** «Así se verá»: sin acciones. */
  preview?: boolean
}>()
defineEmits<{ useful: []; report: []; edit: [] }>()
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
      <ReviewBody :review="review" />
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
