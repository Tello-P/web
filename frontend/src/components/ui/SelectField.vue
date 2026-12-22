<script setup lang="ts" generic="T extends string">
import { useId } from 'vue'
import IconCaret from '~icons/ph/caret-down-bold'
import FieldError from './FieldError.vue'

defineProps<{ label: string; options: { value: T; text: string }[]; disabled?: boolean; error?: string }>()
const model = defineModel<T>({ required: true })
const id = useId()
</script>

<template>
  <div class="min-w-0">
    <label :for="id" class="block text-body font-semibold">{{ label }}</label>
    <span class="relative mt-2 block">
      <select :id="id" v-model="model" :disabled="disabled" :aria-invalid="!!error || undefined" :aria-describedby="error ? `${id}-error` : undefined" :class="[error ? 'border-2 border-fault' : 'border-[1.5px] border-edge', 'min-h-11 w-full appearance-none rounded-control bg-paper py-2 pr-10 pl-3.5 text-body enabled:hover:border-ink disabled:cursor-not-allowed disabled:border-line disabled:bg-petrol-wash disabled:text-ink-soft']">
        <option v-for="o in options" :key="o.value" :value="o.value">{{ o.text }}</option>
      </select>
      <IconCaret class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2" aria-hidden="true" />
    </span>
    <FieldError v-if="error" :id="`${id}-error`" :text="error" />
  </div>
</template>
