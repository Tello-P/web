<script setup lang="ts" generic="T extends string">
import { useId } from 'vue'
import IconCaret from '~icons/ph/caret-down-bold'

defineProps<{ label: string; options: { value: T; text: string }[] }>()
const model = defineModel<T>({ required: true })
const id = useId()
</script>

<template>
  <div class="min-w-0">
    <label :for="id" class="block text-note font-semibold">{{ label }}</label>
    <span class="relative mt-1 block">
      <select :id="id" v-model="model" class="min-h-11 w-full appearance-none rounded-control border-[1.5px] border-edge bg-paper py-2 pr-10 pl-3 text-body hover:border-ink">
        <option v-for="o in options" :key="o.value" :value="o.value">{{ o.text }}</option>
      </select>
      <IconCaret class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2" aria-hidden="true" />
    </span>
  </div>
</template>
