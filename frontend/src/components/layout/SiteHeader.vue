<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, DialogTrigger } from 'reka-ui'
import IconList from '~icons/ph/list-bold'
import IconX from '~icons/ph/x-bold'
import { adminLinks, mainLinks, type Role } from './navigation'
import WordMark from './WordMark.vue'

const { role = 'visitor' } = defineProps<{ role?: Role }>()
defineEmits<{ leave: [] }>()
const open = ref(false)
const route = useRoute()
watch(() => route.fullPath, () => { open.value = false })

const link = 'inline-flex min-h-11 items-center underline-offset-[0.35em] hover:underline aria-[current=page]:font-bold aria-[current=page]:underline aria-[current=page]:decoration-2'
</script>

<template>
  <header class="print:hidden">
    <div class="page flex min-h-18 items-center justify-between gap-6">
      <RouterLink to="/" class="-mx-1 inline-flex min-h-11 items-center rounded-control px-1" aria-label="DocentRate, inicio"><WordMark /></RouterLink>
      <nav class="hidden items-center gap-x-7 md:flex" aria-label="Principal">
        <RouterLink v-for="l in mainLinks[role]" :key="l.to" :to="l.to" :class="link">{{ l.text }}</RouterLink>
        <template v-if="role === 'visitor'">
          <RouterLink to="/login" :class="link">Entrar</RouterLink>
          <RouterLink to="/register" class="inline-flex min-h-11 items-center rounded-control border-[1.5px] border-petrol px-4 font-semibold text-petrol transition-colors duration-150 hover:bg-petrol-wash">Crear cuenta</RouterLink>
        </template>
        <button v-else type="button" :class="link" @click="$emit('leave')">Salir</button>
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
              <RouterLink v-for="l in mainLinks[role]" :key="l.to" :to="l.to" class="py-2.5">{{ l.text }}</RouterLink>
              <template v-if="role === 'visitor'">
                <RouterLink to="/login" class="py-2.5">Entrar</RouterLink>
                <RouterLink to="/register" class="py-2.5 text-petrol">Crear cuenta</RouterLink>
              </template>
              <button v-else type="button" class="py-2.5 text-left" @click="$emit('leave')">Salir</button>
            </nav>
            <nav v-if="role === 'admin'" aria-label="Administración" class="mt-5 flex flex-col rounded-panel bg-petrol-wash px-4 py-3 text-lead font-semibold">
              <RouterLink v-for="l in adminLinks" :key="l.to" :to="l.to" class="py-2">{{ l.text }}</RouterLink>
            </nav>
          </DialogContent>
        </DialogPortal>
      </DialogRoot>
    </div>
    <nav v-if="role === 'admin'" aria-label="Administración" class="hidden bg-petrol-wash md:block">
      <div class="page flex flex-wrap gap-x-7">
        <RouterLink v-for="l in adminLinks" :key="l.to" :to="l.to" :class="link">{{ l.text }}</RouterLink>
      </div>
    </nav>
  </header>
</template>
