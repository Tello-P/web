<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { searchEverywhere } from '../../api/professors'
import ProfessorRow from '../../components/professor/ProfessorRow.vue'
import SiteSearch from '../../components/search/SiteSearch.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import { useLatest } from '../../composables/useLatest'
import { setPageTitle } from '../../composables/usePage'
import { describeProfessor } from '../../composables/useSiteSearch'

const route = useRoute()
const q = computed(() => String(route.query.q ?? '').trim())
const { items, loading, error, load, clear } = useLatest(searchEverywhere, 'No se ha podido buscar.')
const found = computed(() => items.value.filter((p) => p.status === 'published'))

watch(q, (text) => {
  setPageTitle(text ? `«${text}»` : 'Buscar')
  if (text) load(text)
  else clear()
}, { immediate: true })
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <h1 class="text-name font-extrabold tracking-[-0.025em] break-words">{{ q ? `Resultados de «${q}»` : 'Buscar' }}</h1>
    <SiteSearch class="mt-7 max-w-[36rem]" />
    <div v-if="q" class="mt-10 max-w-3xl">
      <LoadingNote v-if="loading" text="Buscando…" />
      <LoadError v-else-if="error" :text="error" @retry="load(q)" />
      <ul v-else-if="found.length" class="space-y-2"><ProfessorRow v-for="p in found" :key="p.id" :professor="p" :detail="describeProfessor(p, q)" /></ul>
      <template v-else>
        <p class="text-lead font-bold">No hay ningún docente que coincida.</p>
        <p class="mt-2 font-reading text-reading">Prueba solo con un apellido o con el nombre de la asignatura, <RouterLink class="link" to="/browse">explora por universidad</RouterLink> o <RouterLink class="link" to="/contribute">propón que lo añadamos</RouterLink>.</p>
      </template>
      <p v-if="items.length === 20" class="mt-4 text-note text-ink-soft">Solo salen los veinte más parecidos. Escribe algo más para afinar.</p>
    </div>
  </div>
</template>
