<script setup lang="ts">
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, DialogTrigger } from 'reka-ui'
import IconX from '~icons/ph/x-bold'

defineProps<{ title: string; description?: string }>()
const open = defineModel<boolean>('open', { default: false })
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogTrigger v-if="$slots.trigger" as-child><slot name="trigger" /></DialogTrigger>
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-ink/50" />
      <DialogContent
        class="fixed inset-x-0 bottom-0 z-50 max-h-[88dvh] overflow-y-auto rounded-t-panel bg-paper p-6 outline-none data-[state=open]:animate-land sm:inset-x-4 sm:top-[8dvh] sm:bottom-auto sm:mx-auto sm:max-h-[84dvh] sm:max-w-xl sm:rounded-panel sm:p-8"
        v-bind="description ? {} : { 'aria-describedby': undefined }"
      >
        <div class="flex items-start justify-between gap-4">
          <DialogTitle class="text-heading font-bold">{{ title }}</DialogTitle>
          <DialogClose class="-mt-2 -mr-2 grid size-11 shrink-0 place-items-center rounded-full hover:bg-petrol-wash" aria-label="Cerrar"><IconX aria-hidden="true" /></DialogClose>
        </div>
        <DialogDescription v-if="description" class="mt-2 text-body text-ink-soft">{{ description }}</DialogDescription>
        <div class="mt-5"><slot /></div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
