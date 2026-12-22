<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useSiteSearch } from '../../composables/useSiteSearch'
import SearchBox from './SearchBox.vue'

/** El buscador de la web, conectado: portada, 404 y docente no disponible. */
const router = useRouter()
const { query, groups, searching, failed } = useSiteSearch()
</script>

<template>
  <SearchBox
    v-model:query="query" label="Docente, asignatura o universidad" :groups="groups" :loading="searching" :failed="failed"
    @select="router.push($event.to)" @submit="router.push({ name: 'search', query: { q: $event } })"
  />
</template>
