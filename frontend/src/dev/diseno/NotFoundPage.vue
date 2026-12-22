<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppShell from '../../components/layout/AppShell.vue'
import EmptyClassroom from '../../components/layout/EmptyClassroom.vue'
import SearchBox from '../../components/search/SearchBox.vue'
import { search } from './mock'

const router = useRouter()
const query = ref('')
const groups = computed(() => search(query.value))
</script>

<template>
  <AppShell>
    <div class="page grid items-center gap-x-16 gap-y-10 pt-10 pb-24 sm:pt-16 lg:grid-cols-2">
      <div>
        <h1 class="text-display font-extrabold tracking-[-0.035em]">Esta aula está vacía</h1>
        <p class="mt-5 max-w-[32rem] font-reading text-lead">La página no existe o ha cambiado de dirección. Busca desde aquí lo que venías a ver.</p>
        <SearchBox v-model:query="query" class="mt-8" :groups="groups" @select="router.push($event.to)" @submit="router.push('/_diseno/docente')" />
        <p class="mt-6">También puedes <RouterLink class="link font-semibold" to="/browse">explorar por universidad</RouterLink> o <RouterLink class="link font-semibold" to="/">volver a la portada</RouterLink>.</p>
      </div>
      <EmptyClassroom class="order-first mx-auto max-w-md lg:order-last lg:max-w-none" />
    </div>
  </AppShell>
</template>
