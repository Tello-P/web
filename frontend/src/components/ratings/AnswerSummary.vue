<script setup lang="ts">
import { computed } from 'vue'
import type { AnswerCount } from '../../types/ratings'
import { capitalize, QUESTIONS } from '../../utils/ratings'
import DotStrip from './DotStrip.vue'

/** «8 de 10 dicen que explica bien», con un punto por respuesta. */
const { answer } = defineProps<{ answer: AnswerCount }>()
const total = computed(() => answer.yes + answer.no)
const text = computed(() => QUESTIONS[answer.key].says)
</script>

<template>
  <li class="grid items-center gap-x-8 gap-y-2 sm:grid-cols-[1fr_minmax(0,16.25rem)]" data-keep>
    <template v-if="total">
      <p>
        <strong class="font-bold tabular-nums">{{ answer.yes }}&nbsp;de&nbsp;{{ total }}</strong>
        {{ answer.yes === 1 ? 'dice' : 'dicen' }} que {{ text }}
      </p>
      <DotStrip class="[--dot:var(--strip-dot,10px)]" :filled="answer.yes" :hollow="answer.no" />
    </template>
    <p v-else class="text-body text-ink-soft sm:col-span-2">
      {{ capitalize(text) }}: nadie ha contestado
    </p>
  </li>
</template>
