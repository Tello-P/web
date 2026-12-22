<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue'
import AppShell from '../../components/layout/AppShell.vue'
import ReviewProgress from '../../components/ratings/ReviewProgress.vue'
import ReviewForm from '../../components/review/ReviewForm.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import { professor, summary, tags } from './mock'

const target = summary.subjects[2]
const published = ref(false)
const heading = useTemplateRef('heading')
async function publish() {
  published.value = true
  await nextTick()
  window.scrollTo(0, 0)
  heading.value?.focus()
}
</script>

<template>
  <AppShell signed-in>
    <div class="page pt-8 pb-16 sm:pt-12">
      <template v-if="published">
        <h1 ref="heading" tabindex="-1" class="text-name font-extrabold tracking-[-0.025em] outline-none">Ya está tu punto</h1>
        <ReviewProgress class="mt-10" :count="target.reviewCount + 1" mine />
        <p class="mt-2 max-w-reading font-reading text-reading">Cuando llegue una reseña más se publicará el resumen de {{ target.subject.name }}. La tuya puedes cambiarla o borrarla en «Mis reseñas».</p>
        <BaseButton class="mt-7" to="/_diseno/docente">Volver a la ficha</BaseButton>
      </template>
      <template v-else>
        <h1 class="text-name font-extrabold tracking-[-0.025em]">Tu reseña</h1>
        <p class="mt-3 mb-10 text-lead text-ink-soft sm:mb-12">{{ target.subject.name }}, con {{ professor.fullName }}</p>
        <ReviewForm :professor-subject="target.professorSubject" :subject="target.subject" :tags="tags" @submit="publish" />
      </template>
    </div>
  </AppShell>
</template>
