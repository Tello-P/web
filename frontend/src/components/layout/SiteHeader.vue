<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, DialogTrigger } from 'reka-ui'
import IconList from '~icons/ph/list-bold'
import IconX from '~icons/ph/x-bold'
import WordMark from './WordMark.vue'

const { links, signedIn = false } = defineProps<{
  links: { text: string; to: string }[]
  signedIn?: boolean
}>()
defineEmits<{ leave: [] }>()
const open = ref(false)
const route = useRoute()
watch(() => route.fullPath, () => { open.value = false })
</script>

<template>
  <header class="print:hidden">
    <div class="page flex min-h-18 items-center justify-between gap-6">
      <RouterLink to="/" class="-mx-1 inline-flex min-h-11 items-center rounded-control px-1" aria-label="DocentRate, inicio"><WordMark /></RouterLink>
      <nav class="hidden items-center gap-x-7 md:flex" aria-label="Principal">
        <RouterLink v-for="l in links" :key="l.to" :to="l.to" class="inline-flex min-h-11 items-center underline-offset-[0.35em] hover:underline aria-[current=page]:font-bold">{{ l.text }}</RouterLink>
        <button v-if="signedIn" type="button" class="min-h-11 underline-offset-[0.35em] hover:underline" @click="$emit('leave')">Salir</button>
        <template v-else>
          <RouterLink to="/login" class="inline-flex min-h-11 items-center underline-offset-[0.35em] hover:underline">Entrar</RouterLink>
          <RouterLink to="/register" class="inline-flex min-h-11 items-center rounded-control border-[1.5px] border-petrol px-4 font-semibold text-petrol transition-colors duration-150 hover:bg-petrol-wash">Crear cuenta</RouterLink>
        </template>
      </nav>
      <DialogRoot v-model:open="open">
        <DialogTrigger class="-mr-2 inline-flex min-h-11 items-center gap-2 rounded-control px-2 font-semibold md:hidden">Menú <IconList aria-hidden="true" /></DialogTrigger>
        <DialogPortal>
          <DialogOverlay class="fixed inset-0 z-40 bg-ink/50" />
          <DialogContent class="fixed inset-x-0 top-0 z-50 max-h-dvh overflow-y-auto bg-paper px-4 pb-8 outline-none" :aria-describedby="undefined">
            <div class="flex min-h-18 items-center justify-between">
              <DialogTitle class="text-body font-semibold text-ink-soft">Menú</DialogTitle>
              <DialogClose class="-mr-2 inline-flex min-h-11 items-center gap-2 rounded-control px-2 font-semibold">Cerrar <IconX aria-hidden="true" /></DialogClose>
            </div>
            <nav aria-label="Principal" class="flex flex-col text-heading font-bold">
              <RouterLink v-for="l in links" :key="l.to" :to="l.to" class="py-2.5">{{ l.text }}</RouterLink>
              <button v-if="signedIn" type="button" class="py-2.5 text-left" @click="$emit('leave')">Salir</button>
              <template v-else>
                <RouterLink to="/login" class="py-2.5">Entrar</RouterLink>
                <RouterLink to="/register" class="py-2.5 text-petrol">Crear cuenta</RouterLink>
              </template>
            </nav>
          </DialogContent>
        </DialogPortal>
      </DialogRoot>
    </div>
  </header>
</template>
