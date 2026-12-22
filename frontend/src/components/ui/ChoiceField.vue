<script setup lang="ts" generic="T extends string | number | boolean">
import { computed, useId } from 'vue'
import FieldError from './FieldError.vue'

const { label, options, hint = '', error = '', optional = false } = defineProps<{
  label: string
  options: { value: T; text: string }[]
  hint?: string
  error?: string
  /** Enseña «Sin contestar» y permite quitar la respuesta: vacío nunca es «no». */
  optional?: boolean
}>()
const model = defineModel<T | null>({ default: null })
const id = useId()
const described = computed(() => [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ') || undefined)
</script>

<template>
  <div
    role="radiogroup"
    :aria-labelledby="`${id}-label`" :aria-describedby="described"
    :aria-invalid="!!error || undefined" :aria-required="!optional || undefined"
    :class="['min-w-0', { 'sm:flex sm:flex-wrap sm:items-center sm:justify-between sm:gap-x-6 sm:gap-y-1.5': optional }]"
  >
    <p :id="`${id}-label`" :class="optional ? 'text-body' : 'text-lead font-bold'">{{ label }}</p>
    <p v-if="hint" :id="`${id}-hint`" class="mt-0.5 text-body text-ink-soft">{{ hint }}</p>
    <div :class="['flex flex-wrap items-center gap-2', optional ? 'mt-2 sm:my-0.5' : 'mt-3']">
      <label v-for="o in options" :key="String(o.value)" class="relative grid min-h-11 min-w-16 cursor-pointer">
        <input v-model="model" type="radio" :name="id" :value="o.value" class="peer absolute inset-0 cursor-pointer appearance-none rounded-control">
        <span
          :class="[
            'pointer-events-none relative grid place-items-center rounded-control border-[1.5px] px-4 text-body font-semibold tabular-nums transition-colors duration-150 peer-checked:border-ink peer-checked:bg-ink peer-checked:text-paper peer-hover:not-peer-checked:bg-petrol-wash',
            error ? 'border-fault' : 'border-edge',
          ]"
        >{{ o.text }}</span>
      </label>
      <span v-if="optional" class="grid min-h-11 w-26 items-center px-1.5 text-note whitespace-nowrap">
        <button v-if="model !== null" type="button" class="link min-h-11 text-left" :aria-label="`Quitar respuesta: ${label}`" @click="model = null">Quitar</button>
        <span v-else class="text-ink-soft">Sin contestar</span>
      </span>
    </div>
    <FieldError v-if="error" :id="`${id}-error`" :text="error" />
  </div>
</template>
