<script setup lang="ts">
import { legal } from '../../config/legal'
import { formatDate } from '../../utils/ratings'
import NoticeBox from '../ui/NoticeBox.vue'

/** Página de texto. `draft` avisa de que un jurista aún no la ha validado. */
defineProps<{ title: string; lead?: string; draft?: boolean }>()
</script>

<template>
  <article class="page pt-8 pb-24 sm:pt-12">
    <h1 class="max-w-4xl text-name font-extrabold tracking-[-0.025em]">{{ title }}</h1>
    <p v-if="lead" class="mt-5 max-w-[38rem] font-reading text-lead">{{ lead }}</p>
    <NoticeBox v-if="draft && !legal.validated" class="mt-7 max-w-reading" title="Es un borrador">
      Describe lo que hace la web hoy, pero aún no lo ha revisado un jurista. Lo marcado como pendiente falta por completar.
    </NoticeBox>
    <div class="prose mt-10"><slot /></div>
    <slot name="after" />
    <p v-if="draft" class="mt-12 text-note text-ink-soft">Última revisión: {{ formatDate(legal.updatedAt) }}.</p>
  </article>
</template>
