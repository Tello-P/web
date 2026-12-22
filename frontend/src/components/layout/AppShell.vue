<script setup lang="ts">
import type { Role } from './navigation'
import SiteFooter from './SiteFooter.vue'
import SiteHeader from './SiteHeader.vue'
import StatusBar from './StatusBar.vue'

/** Marco de toda la web. La clase `dr` activa src/styles/base.css. Cada vista pone su propio `page`. */
defineProps<{ role?: Role }>()
defineEmits<{ leave: [] }>()
</script>

<template>
  <div class="dr flex min-h-dvh flex-col">
    <a href="#contenido" class="sr-only rounded-control bg-paper px-4 py-3 font-semibold focus:not-sr-only focus:fixed! focus:top-3 focus:left-3 focus:z-50">Saltar al contenido</a>
    <StatusBar />
    <SiteHeader :role="role" @leave="$emit('leave')" />
    <main id="contenido" tabindex="-1" class="flex-1"><slot /></main>
    <SiteFooter />
  </div>
</template>
