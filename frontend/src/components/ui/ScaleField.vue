<script setup lang="ts">
import { computed, useId } from 'vue'
import FieldError from './FieldError.vue'

/** Nota del 1 al 10. Nace sin elegir; la elegida es el punto de quien responde. */
const { label, low, high, hint = '', error = '' } = defineProps<{
  label: string
  low: string
  high: string
  hint?: string
  error?: string
}>()
const model = defineModel<number | null>({ default: null })
const id = useId()
const described = computed(() => [hint && `${id}-hint`, `${id}-ends`, error && `${id}-error`].filter(Boolean).join(' '))
</script>

<template>
  <fieldset
    role="radiogroup" aria-required="true"
    :aria-labelledby="`${id}-label`" :aria-describedby="described" :aria-invalid="!!error || undefined"
    class="min-w-0"
  >
    <legend class="flex w-full items-baseline justify-between gap-4">
      <span :id="`${id}-label`" class="text-lead font-bold">{{ label }}</span>
      <span :class="['shrink-0 text-body tabular-nums', model ? 'font-bold' : 'text-ink-soft']" aria-hidden="true">
        {{ model ? `${model}\u00a0/\u00a010` : 'Sin elegir' }}
      </span>
    </legend>
    <p v-if="hint" :id="`${id}-hint`" class="mt-0.5 text-body text-ink-soft">{{ hint }}</p>
    <div :class="['mt-3 grid grid-cols-5 rounded-panel bg-petrol-wash p-1.5 sm:grid-cols-10', { 'outline-2 outline-fault': error }]">
      <label v-for="n in 10" :key="n" class="relative grid min-h-12 cursor-pointer place-items-center">
        <input
          v-model="model" type="radio" :name="id" :value="n"
          class="peer absolute inset-0 cursor-pointer appearance-none rounded-control"
        >
        <span class="pointer-events-none relative grid size-11 place-items-center rounded-full border-2 border-transparent text-body font-semibold tabular-nums transition-colors duration-150 peer-checked:border-ink peer-checked:bg-you peer-checked:font-extrabold peer-hover:not-peer-checked:bg-petrol-tint">{{ n }}</span>
      </label>
    </div>
    <p :id="`${id}-ends`" class="mt-1.5 flex justify-between text-note text-ink-soft">
      <span>1, {{ low.toLowerCase() }}</span><span>10, {{ high.toLowerCase() }}</span>
    </p>
    <FieldError v-if="error" :id="`${id}-error`" :text="error" />
  </fieldset>
</template>
