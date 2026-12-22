<script setup lang="ts">
import SiteSearch from '../search/SiteSearch.vue'
import EmptyClassroom from './EmptyClassroom.vue'

defineProps<{ title: string }>()
</script>

<template>
  <div class="page grid items-center gap-x-16 gap-y-10 pt-10 pb-24 sm:pt-16 lg:grid-cols-2">
    <div>
      <h1 class="text-display font-extrabold tracking-[-0.035em]">{{ title }}</h1>
      <div class="mt-5 max-w-[32rem] font-reading text-lead"><slot /></div>
      <SiteSearch class="mt-8" />
      <p class="mt-6"><slot name="links">También puedes <RouterLink class="link font-semibold" to="/browse">explorar por universidad</RouterLink> o <RouterLink class="link font-semibold" to="/">volver a la portada</RouterLink>.</slot></p>
    </div>
    <EmptyClassroom class="order-first mx-auto max-w-md lg:order-last lg:max-w-none" />
  </div>
</template>
