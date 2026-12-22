<script setup lang="ts">
import { computed, useId } from 'vue'
import IconCheck from '~icons/ph/check-bold'

const { label, options, max = 5 } = defineProps<{
  label: string
  options: { id: string; name: string }[]
  max?: number
}>()
const model = defineModel<string[]>({ default: () => [] })
const id = useId()
const full = computed(() => model.value.length >= max)
</script>

<template>
  <fieldset class="min-w-0" :aria-describedby="`${id}-count`">
    <legend class="text-body">{{ label }}</legend>
    <p :id="`${id}-count`" class="mt-0.5 text-note text-ink-soft" aria-live="polite">
      {{ full ? `Has elegido ${max}, el máximo. Quita una para cambiarla.` : `${model.length} de ${max} como máximo` }}
    </p>
    <div class="mt-3 flex flex-wrap gap-2">
      <label v-for="o in options" :key="o.id" class="relative inline-grid min-h-11">
        <input
          v-model="model" type="checkbox" :value="o.id" :disabled="full && !model.includes(o.id)"
          class="peer absolute inset-0 cursor-pointer appearance-none rounded-full disabled:cursor-not-allowed"
        >
        <span class="pointer-events-none relative inline-flex items-center gap-1.5 rounded-full border-[1.5px] border-edge px-4 text-body transition-colors duration-150 peer-checked:border-ink peer-checked:bg-ink peer-checked:text-paper peer-disabled:border-line peer-disabled:text-ink-soft peer-enabled:peer-hover:not-peer-checked:bg-petrol-wash">
          <IconCheck v-if="model.includes(o.id)" aria-hidden="true" />{{ o.name }}
        </span>
      </label>
    </div>
  </fieldset>
</template>
