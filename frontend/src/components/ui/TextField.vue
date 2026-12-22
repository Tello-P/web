<script setup lang="ts">
import { computed, useId } from 'vue'
import FieldError from './FieldError.vue'

defineOptions({ inheritAttrs: false })
const { label, hint = '', error = '', optional = false, multiline = false } = defineProps<{
  label: string
  hint?: string
  error?: string
  optional?: boolean
  multiline?: boolean
}>()
const model = defineModel<string>({ default: '' })
const id = useId()
const described = computed(() => [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ') || undefined)
</script>

<template>
  <div>
    <label :for="id" class="block text-body font-semibold">
      {{ label }}<span v-if="optional" class="font-normal text-ink-soft"> (opcional)</span>
    </label>
    <p v-if="hint" :id="`${id}-hint`" class="mt-0.5 text-note text-ink-soft">{{ hint }}</p>
    <component
      :is="multiline ? 'textarea' : 'input'"
      :id="id"
      :value="model"
      :aria-invalid="!!error || undefined"
      :aria-describedby="described"
      v-bind="$attrs"
      :class="[
        'mt-2 block w-full rounded-control bg-paper px-3.5 py-2.5 text-body placeholder:text-ink-soft',
        'disabled:cursor-not-allowed disabled:border-line disabled:bg-petrol-wash disabled:text-ink-soft',
        multiline ? 'min-h-28' : 'min-h-11',
        error ? 'border-2 border-fault' : 'border-[1.5px] border-edge hover:border-ink',
      ]"
      @input="model = ($event.target as HTMLInputElement).value"
    />
    <FieldError v-if="error" :id="`${id}-error`" :text="error" />
  </div>
</template>
