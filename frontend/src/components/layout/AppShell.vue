<script setup lang="ts">
import SiteFooter from './SiteFooter.vue'
import SiteHeader from './SiteHeader.vue'

/** Marco de toda página nueva. La clase `dr` activa src/styles/base.css. */
defineProps<{ signedIn?: boolean; links?: { text: string; to: string }[] }>()
defineEmits<{ leave: [] }>()
</script>

<template>
  <div class="dr flex min-h-dvh flex-col">
    <a href="#contenido" class="sr-only rounded-control bg-paper px-4 py-3 font-semibold focus:not-sr-only focus:fixed! focus:top-3 focus:left-3 focus:z-50">Saltar al contenido</a>
    <SiteHeader
      :signed-in="signedIn" :links="links ?? [{ text: 'Explorar', to: '/browse' }, { text: 'Soy docente', to: '/para-docentes' }]"
      @leave="$emit('leave')"
    />
    <main id="contenido" tabindex="-1" class="flex-1 outline-none"><slot /></main>
    <SiteFooter />
  </div>
</template>
